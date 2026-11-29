<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\MarksGrade;
use App\Models\MarkSheet;
use App\Models\Result;
use App\Models\SchoolClass;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ResultController extends Controller
{
    public function index(Request $request)
    {
        $exams = Exam::with('examType')->latest()->get();
        $classes = SchoolClass::where('status', 1)->get();

        $selectedExamId = $request->exam_id;
        $selectedClassId = $request->class_id;
        $selectedSectionId = $request->section_id;

        $sections = collect();
        $results = collect();

        if ($selectedClassId) {
            $sections = DB::table('school_class_section')
                ->join('sections', 'school_class_section.section_id', '=', 'sections.id')
                ->where('school_class_section.school_class_id', $selectedClassId)
                ->select('sections.id', 'sections.name')
                ->get();
        }

        if ($selectedExamId && $selectedClassId && $selectedSectionId) {
            $results = Result::with(['enrollment.student', 'grade'])
                ->where('exam_id', $selectedExamId)
                ->where('class_id', $selectedClassId)
                ->where('section_id', $selectedSectionId)
                ->whereHas('enrollment.student') // soft-deleted student ki result row list mein nahi (row DB mein rehti hai)
                ->orderBy('position')
                ->get();
        }

        $isPublished = $selectedExamId
            ? (bool) Exam::whereKey($selectedExamId)->value('publish_result')
            : false;

        return view('admin.result.index', compact(
            'exams', 'classes', 'sections', 'results',
            'selectedExamId', 'selectedClassId', 'selectedSectionId', 'isPublished'
        ));
    }

    public function getSectionsByClass($classId)
    {
        $sections = DB::table('school_class_section')
            ->join('sections', 'school_class_section.section_id', '=', 'sections.id')
            ->where('school_class_section.school_class_id', $classId)
            ->select('sections.id', 'sections.name')
            ->get();

        return response()->json($sections);
    }

    public function calculate(Request $request)
    {
        $request->validate([
            'exam_id' => 'required|exists:exams,id',
            'class_id' => 'required|exists:school_class,id',
            'section_id' => 'required|exists:sections,id',
        ]);

        // Published result dobara calculate nahi hota (marks/positions change na hon)
        if (Exam::whereKey($request->exam_id)->value('publish_result')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Result is published. Unpublish it first to recalculate.',
            ], 422);
        }

        $examId = $request->exam_id;
        $classId = $request->class_id;
        $sectionId = $request->section_id;

        // ===== 1. Fail threshold: derive from lowest grade's max_percentage =====
        $lowestGrade = MarksGrade::where('exam_id', $examId)
            ->orderBy('min_percentage', 'asc')
            ->first();

        if (!$lowestGrade) {
            return response()->json([
                'status' => 'error',
                'message' => 'No grades defined for this Exam. Please set up Marks Grade first.',
            ], 422);
        }

        $failThreshold = $lowestGrade->max_percentage; // e.g. F = 0-49, threshold = 49

        // ===== 2. Get all subjects scheduled for this exam+class (total possible marks) =====
        $schedules = ExamSchedule::where('exam_id', $examId)
            ->where('class_id', $classId)
            ->get();

        if ($schedules->isEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => 'No Exam Schedule found for this Exam+Class.',
            ], 422);
        }

        $totalMaxMarks = $schedules->sum('max_marks');
        $subjectIds = $schedules->pluck('subject_id');

        // ===== 3. Get all active students of this class-section =====
        // Exam ka apna session: promotion ke baad purana exam dobara calculate ho to usi saal ki rows li jayen
        $examYearId = Exam::whereKey($examId)->value('academic_year_id');

        $enrollments = Enrollment::where('class_id', $classId)
            ->where('section_id', $sectionId)
            ->when($examYearId, function ($q) use ($examYearId) {
                $q->where('academic_year_id', $examYearId)
                  ->whereIn('enroll_status', [1, 2, 3, 5]); // Active + Promoted / Detained / Passed Out
            }, function ($q) {
                $q->where('enroll_status', 1); // exam ka saal nahi: purana behaviour
            })
            ->whereHas('student') // soft-deleted student ka result generate nahi hota
            ->get();

        if ($enrollments->isEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => 'No active students found in this Class/Section.',
            ], 422);
        }

        // ===== 4. Get all marks for this exam+class+section+subjects in one query =====
        $allMarks = MarkSheet::where('exam_id', $examId)
            ->where('class_id', $classId)
            // old: ->where('section_id', $sectionId) (mark_sheets.section_id = section at entry time, so a student moved to this section lost his earlier marks)
            ->whereIn('enrollment_id', $enrollments->pluck('id'))
            ->whereIn('subject_id', $subjectIds)
            ->get()
            ->groupBy('enrollment_id');

        // ===== 5. Get all grades for this exam, sorted high to low (for lookup) =====
        $grades = MarksGrade::where('exam_id', $examId)
            ->orderBy('min_percentage', 'desc')
            ->get();

        // ===== 6. Calculate each student's result =====
        $studentResults = [];

        $maxBySubject = $schedules->pluck('max_marks', 'subject_id'); // subject_id => schedule max marks
        $scheduleBySubject = $schedules->keyBy('subject_id'); // subject_id => schedule (theory + practical evaluate())

        // T372 R2: grouped class (2+ groups) mein student sirf apne group + common subjects ka hisaab pata hai (ek hi query, N+1 nahi)
        $classGrouped = !empty(SchoolClass::classGroupIds($classId));
        $classSubjectRows = $classGrouped
            ? DB::table('class_subject')->where('class_id', $classId)->get(['subject_id', 'group_id'])
            : collect();

        foreach ($enrollments as $enrollment) {
            $marksForStudent = $allMarks->get($enrollment->id, collect());

            // T372 R2: null = koi filter nahi (class grouped nahi, ya student ka group abhi NULL)
            $allowedSubjectIds = null;
            $studentSchedules = $schedules;
            if ($classGrouped && $enrollment->group_id) {
                $gid = (int) $enrollment->group_id;
                $allowedSubjectIds = $classSubjectRows
                    ->filter(function ($r) use ($gid) {
                        return $r->group_id === null || (int) $r->group_id === $gid;
                    })
                    ->pluck('subject_id')->map(fn($id) => (int) $id)->unique()->all();
                // purani out-of-group mark rows (group set hone se pehle ki) result mein nahi jati
                $marksForStudent = $marksForStudent->filter(fn($m) => in_array((int) $m->subject_id, $allowedSubjectIds, true))->values();
                $studentSchedules = $schedules->filter(fn($s) => in_array((int) $s->subject_id, $allowedSubjectIds, true));
            }
            // old: $obtainedMarks = $marksForStudent->sum('marks_obtained');

            // Per mark row: theory + practical via the shared ExamSchedule::evaluate()
            $obtainedMarks = 0;
            $rowsMaxMarks = 0;
            $failedSubjects = 0;
            foreach ($marksForStudent as $m) {
                $schedule = $scheduleBySubject->get($m->subject_id);
                if (!$schedule) {
                    continue;
                }
                $eval = $schedule->evaluate($m);
                $obtainedMarks += $eval['obtained'];
                $rowsMaxMarks += $eval['max'];
                if ($eval['failed']) {
                    $failedSubjects++;
                }
            }

            // Total = max marks (theory + practical) of the subjects that have a marks row for THIS student
            // (blank mark = 0, subject still counts); no rows at all = full schedule total (old behaviour)
            // old: $studentMaxMarks = $marksForStudent->isNotEmpty() ? $marksForStudent->sum(fn ($m) => (float) ($maxBySubject[$m->subject_id] ?? 0)) : $totalMaxMarks;
            $studentMaxMarks = $marksForStudent->isNotEmpty()
                ? $rowsMaxMarks
                : $studentSchedules->sum(fn ($s) => (float) $s->max_marks + (float) $s->practical_max_marks); // T372 R2: old $schedules (poori class)

            // old: $percentage = $totalMaxMarks > 0 ? round(($obtainedMarks / $totalMaxMarks) * 100, 2) : 0;
            $percentage = $studentMaxMarks > 0 ? round(($obtainedMarks / $studentMaxMarks) * 100, 2) : 0;

            // Grade lookup
            // old: $grades->first(fn ($g) => $percentage >= $g->min_percentage && $percentage <= $g->max_percentage)
            // (69.71 fell between C 60-69 and B 70-79 = no grade). Ranges are continuous: a percentage belongs to the
            // highest grade whose min_percentage <= percentage ($grades is sorted by min_percentage desc).
            $grade = $grades->first(function ($g) use ($percentage) {
                return $percentage >= $g->min_percentage;
            });

            // old: $status = $percentage > $failThreshold ? 'Pass' : 'Fail';
            // New rule: only failed subjects count. 0 = Pass, 1 = Promoted (1 Subject, saved as Pass), 2+ = Fail.
            // No mark rows at all = Fail (same as the old behaviour, 0 rows would otherwise mean 0 failures).
            $status = ($marksForStudent->isEmpty() || $failedSubjects >= 2) ? 'Fail' : 'Pass';

            $studentResults[] = [
                'failed_subjects' => $marksForStudent->isEmpty() ? $studentSchedules->count() : $failedSubjects, // T372 R2: old $schedules->count()
                'enrollment_id' => $enrollment->id,
                'total_marks' => $studentMaxMarks, // old: $totalMaxMarks
                'obtained_marks' => $obtainedMarks,
                'percentage' => $percentage,
                'grade_id' => $grade->id ?? null,
                'status' => $status,
            ];
        }

        // ===== 7. Rank/Position: sort by obtained_marks descending =====
        usort($studentResults, function ($a, $b) {
            return $b['obtained_marks'] <=> $a['obtained_marks'];
        });

        $position = 1;
        foreach ($studentResults as $index => &$result) {
            // handle ties: same marks = same position
            if ($index > 0 && $result['obtained_marks'] < $studentResults[$index - 1]['obtained_marks']) {
                $position = $index + 1;
            }
            $result['position'] = $position;
        }
        unset($result);

        // ===== 8. Save/update results =====
        foreach ($studentResults as $result) {
            Result::updateOrCreate(
                [
                    'exam_id' => $examId,
                    'enrollment_id' => $result['enrollment_id'],
                ],
                [
                    'class_id' => $classId,
                    'section_id' => $sectionId,
                    'total_marks' => $result['total_marks'],
                    'obtained_marks' => $result['obtained_marks'],
                    'percentage' => $result['percentage'],
                    'grade_id' => $result['grade_id'],
                    'position' => $result['position'],
                    'status' => $result['status'],
                    'failed_subjects' => min(255, $result['failed_subjects']),
                ]
            );
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Results calculated successfully for ' . count($studentResults) . ' student(s).',
        ]);
    }
}
