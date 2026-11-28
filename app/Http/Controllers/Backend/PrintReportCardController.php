<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\MarkSheet;
use App\Models\MarksGrade;
use App\Models\PrintReportCard;
use App\Models\ReportCardTemplate;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\SiteSetting;
use App\Models\StudentSkillMark;
use App\Services\PrintDesignService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PrintReportCardController extends Controller
{
    /**
     * Criteria selection page: Exam / Class / Section / Report Card Template
     */
    public function index()
    {
        $exams     = Exam::orderBy('name')->get();
        $classes   = SchoolClass::where('status', 1)->orderBy('numeric_name')->get();
        $templates = ReportCardTemplate::orderBy('template_name')->get();
 
        return view('admin.print_report_card.index', compact('exams', 'classes', 'templates'));
    }
    // End Method
 
    /**
     * AJAX: sections for a class (same pattern as Print Marksheet)
     */
    public function getSectionsByClass($classId)
    {
        $class = SchoolClass::findOrFail($classId);
 
        $sections = $class->sections()
            ->where('school_class_section.status', 1)
            ->get();
 
        return response()->json($sections);
    }
    // End Method
 
    /**
     * AJAX: enrollments that have a Result for the selected exam, ordered by roll_no
     * (identical filter logic to PrintMarksheetController::getStudents)
     */
    public function getStudents(Request $request)
    {
        $request->validate([
            'exam_id'    => 'required|exists:exams,id',
            'class_id'   => 'required|exists:school_class,id',
            'section_id' => 'required|exists:sections,id',
        ]);
 
        $examYearId = Exam::whereKey($request->exam_id)->value('academic_year_id');

        $enrollments = Enrollment::with('student.parent')
            ->where('class_id', $request->class_id)
            ->where('section_id', $request->section_id)
            ->when($examYearId, function ($q) use ($examYearId) {
                $q->where('academic_year_id', $examYearId)
                  ->whereIn('enroll_status', [1, 2, 3, 5, Enrollment::STATUS_LEFT]); // Active + Promoted / Detained / Passed Out + School Left (old: [1, 2, 3, 5])
            }, function ($q) {
                $q->where('enroll_status', 1); // exam ka saal nahi: purana behaviour
            })
            ->whereHas('student') // soft-deleted student list mein nahi
            ->whereHas('result', function ($q) use ($request) {
                $q->where('exam_id', $request->exam_id);
            })
            ->get()
            ->sortBy(fn ($e) => $e->roll_no)
            ->values()
            ->map(fn ($e) => [ // sirf zaroori fields (students table mein name/father_name column nahi hain)
                'id'          => $e->id,
                'admission_no' => $e->student->admission_no, // T346: same columns as the other print pages
                'photo'       => $e->student->photo_url,
                'roll_no'     => $e->roll_no,
                'name'        => $e->student->full_name,
                'father_name' => optional($e->student->parent)->father_name,
            ]);
 
        return response()->json($enrollments);
    }
    // End Method
 
    /**
     * Resolve the attendance-range END date for a given exam:
     * latest exam_schedules.date for that exam+class (last paper date).
     * Falls back to today if no schedule rows exist yet.
     */
    protected function resolveAttendanceEndDate(Exam $exam, int $classId): Carbon
    {
        $lastScheduleDate = ExamSchedule::where('exam_id', $exam->id)
            ->where('class_id', $classId)
            ->max('date');
 
        return $lastScheduleDate ? Carbon::parse($lastScheduleDate) : now();
    }
    // End Method
 
    /**
     * Replace [bracket] placeholders in template body_text/footer_text with
     * actual student data — same convention as Marksheet Template placeholders.
     * Assumption: student fields (father_name, mother_name, admission_no, dob)
     * live on the Student model via $enrollment->student — confirm if different.
     */
    protected function renderTemplateText(?string $text, Enrollment $enrollment, Exam $exam): string
    {
        if (!$text) {
            return '';
        }
 
        $student = $enrollment->student;
 
        $replacements = [
            '[name]'          => $student->full_name ?? '',
            '[father_name]'   => optional($student->parent)->father_name ?? '',
            '[mother_name]'   => optional($student->parent)->mother_name ?? '',
            '[admission_no]'  => $student->admission_no ?? '',
            '[roll_number]'   => $enrollment->roll_no ?? '',
            '[class]'         => $enrollment->schoolClass->name ?? '',
            '[section]'       => $enrollment->section->name ?? '',
            '[exam_name]'     => $exam->name ?? '',
            '[dob]'           => $student->date_of_birth ? Carbon::parse($student->date_of_birth)->format('d M Y') : '',
        ];
 
        // "Class [class]" + a class name that already has the word "Class" would print "Class Class 1 A": drop the typed word then (same as the marksheet)
        if (stripos((string) ($enrollment->schoolClass->name ?? ''), 'class') !== false) {
            $text = preg_replace('/\bclass\s+(?=\[class\])/i', '', $text);
        }

        return strtr($text, $replacements);
    }
    // End Method
 
    /**
     * Build + issue report cards for selected enrollments, log to print_report_cards,
     * return the printable view (same shape as PrintMarksheetController::generate)
     */
    public function generate(Request $request)
    {
        $request->validate([
            'exam_id'          => 'required|exists:exams,id',
            'class_id'         => 'required|exists:school_class,id',
            'template_id'      => 'required|exists:report_card_templates,id',
            'enrollment_ids'   => 'required|array|min:1',
            'enrollment_ids.*' => 'exists:enrollments,id',
        ]);
 
        $exam         = Exam::with('academicYear')->findOrFail($request->exam_id);
        $template     = ReportCardTemplate::findOrFail($request->template_id);
        $academicYear = $exam->academicYear;
 
        // School name, logo, address, phone, email — always live from Site Settings,
        // never stored on the template itself
        // old: $siteSetting = SiteSetting::first();
        $siteSetting = SiteSetting::current();

        $attendanceFrom = Carbon::parse($academicYear->start_date);
        $attendanceTo   = $this->resolveAttendanceEndDate($exam, (int) $request->class_id);

        // T346 R2: subject max / pass marks from the exam schedule (mark_sheets has no total column), grade scale of the exam
        $examSchedules = ExamSchedule::where('exam_id', $exam->id)
            ->where('class_id', $request->class_id)
            ->get()
            ->keyBy('subject_id');
        $grades = MarksGrade::where('exam_id', $exam->id)->orderBy('min_percentage', 'desc')->get();
        $sizes = []; // class-section size for "position / students"
        // T357 R2: any subject of this exam + class has a practical part = every card of the class prints the wide Theory / Practical table
        $hasPractical = $examSchedules->contains(fn ($s) => $s->hasPractical());

        $sheets = collect();
 
        foreach ($request->enrollment_ids as $enrollmentId) {
 
            $enrollment = Enrollment::with(['student.parent', 'schoolClass', 'section', 'academicYear'])
                ->findOrFail($enrollmentId);

            // Attendance start: enrollment ki apni year row + class ki dates (class group override ho to us ki), warna exam ke year ki
            $sheetFrom = $attendanceFrom;
            if ($enrollment->academicYear) {
                $classStart = $enrollment->academicYear->datesForClass((int) $enrollment->class_id)[0];
                $sheetFrom  = $classStart ? Carbon::parse($classStart) : $attendanceFrom;
            }

            // Marks & Grade -> ALWAYS current exam only (no cumulative logic here)
            $result = Result::with('grade')
                ->where('enrollment_id', $enrollmentId)
                ->where('exam_id', $exam->id)
                ->first();
 
            // old: MarkSheet::where(...)->get(); ($mark->total_marks / $mark->grade did not exist, so Total and Grade printed "-")
            $subjectMarks = MarkSheet::with('subject')
                ->where('enrollment_id', $enrollmentId)
                ->where('exam_id', $exam->id)
                ->get()
                ->map(function ($mark) use ($examSchedules, $grades) {
                    $schedule = $examSchedules->get($mark->subject_id);
                    $mark->max_marks     = $schedule->max_marks ?? '-';
                    $mark->passing_marks = $schedule->passing_marks ?? '-';
                    $mark->total_marks   = $mark->max_marks; // name the Classic layout reads
                    // T357 R2: theory + practical values of this subject (ev = ExamSchedule::evaluate), null when the subject is not scheduled
                    $mark->practical_max_marks     = $schedule->practical_max_marks ?? null;
                    $mark->practical_passing_marks = $schedule->practical_passing_marks ?? null;
                    $mark->ev = $schedule ? $schedule->evaluate($mark) : null;
                    $pct = (is_numeric($mark->max_marks) && $mark->max_marks > 0 && is_numeric($mark->marks_obtained))
                        ? round($mark->marks_obtained / $mark->max_marks * 100, 2)
                        : null;
                    // a subject with a practical part: grade from the combined (theory + practical) percentage
                    if ($mark->ev && $mark->ev['has_practical'] && $mark->ev['max'] > 0) {
                        $pct = round($mark->ev['obtained'] / $mark->ev['max'] * 100, 2);
                    }
                    $mark->grade_label = $pct !== null ? PrintDesignService::gradeFor($pct, $grades) : '-';
                    return $mark;
                });
 
            // Attendance -> cumulative, session start to this exam's date
            $attendance = Attendance::where('enrollment_id', $enrollmentId)
                ->whereBetween('attendance_date', [
                    $sheetFrom->toDateString(),
                    $attendanceTo->toDateString(),
                ])
                ->get();
 
            $totalDays   = $attendance->count();
            $presentDays = $attendance->whereIn('status', [1, 2])->count(); // Present + Late
            // old: ... : 0; (no marked days printed "0%"; now null = "-")
            $attendancePercentage = $totalDays > 0
                ? round(($presentDays / $totalDays) * 100, 2)
                : null;
 
            // Co-curricular / Behavioral -> current exam only (same as Marks & Grade)
            $skillMarks = StudentSkillMark::with(['area.category', 'grade'])
                ->where('enrollment_id', $enrollmentId)
                ->where('exam_id', $exam->id)
                ->get();
 
            // Position = "rank / students with a result in the same class-section" (same as the marksheet)
            $totalStudents = null;
            if ($result) {
                $key = $result->class_id . '-' . $result->section_id;
                $sizes[$key] ??= Result::where('exam_id', $exam->id)->where('class_id', $result->class_id)->where('section_id', $result->section_id)->count();
                $totalStudents = $sizes[$key];
            }

            $sheets->push([
                'enrollment' => $enrollment,
                'student'    => $enrollment->student,
                'result'     => $result,
                'subjectMarks' => $subjectMarks,
                'grades'     => $grades,
                'total_students' => $totalStudents,
                'has_practical'  => $hasPractical,
                'promotion'  => $template->show_promotion_status ? $this->promotionStatus($enrollment) : null,
                'attendance' => [
                    'from'       => $sheetFrom,
                    'to'         => $attendanceTo,
                    'total_days' => $totalDays,
                    'present'    => $presentDays,
                    'percentage' => $attendancePercentage,
                ],
                'skillMarks' => $skillMarks,
                'bodyText'   => $this->renderTemplateText($template->body_text, $enrollment, $exam),
                'footerText' => $this->renderTemplateText($template->footer_text, $enrollment, $exam),
            ]);
 
            PrintReportCard::updateOrCreate([
                'enrollment_id' => $enrollmentId,
                'exam_id'       => $exam->id,
                'template_id'   => $template->id,
            ], [
                'issued_by'     => Auth::id(),
                'issued_at'     => now(),
            ]);
        }
 
        // old: return view('admin.print_report_card.print', compact('sheets', 'exam', 'template', 'siteSetting'));
        $branding  = PrintDesignService::branding($siteSetting, $template);
        $isPreview = false;

        return view('admin.print_report_card.print', compact('sheets', 'exam', 'template', 'siteSetting', 'branding', 'isPreview'));
    }
    // End Method

    /**
     * Promotion status from the exam's enrollment row (Student Promotion sets it): 2 Promoted (+ class of the next
     * session's enrollment), 3 Detained, 5 Passed Out, 6 School Left; anything else = '-' (not decided yet)
     */
    protected function promotionStatus(Enrollment $enrollment): string
    {
        switch ((int) $enrollment->enroll_status) {
            case 2:
                $start = optional($enrollment->academicYear)->start_date;
                $next = Enrollment::with(['schoolClass', 'academicYear'])
                    ->where('student_id', $enrollment->student_id)
                    ->where('id', '!=', $enrollment->id)
                    ->get()
                    ->filter(fn ($e) => $start && optional($e->academicYear)->start_date > $start)
                    ->sortBy(fn ($e) => $e->academicYear->start_date)
                    ->first();

                return $next && $next->schoolClass ? 'Promoted to ' . $next->schoolClass->name : 'Promoted';
            case 3:
                return 'Detained';
            case 5:
                return 'Passed Out';
            case Enrollment::STATUS_LEFT:
                return 'School Left';
            default:
                return '-';
        }
    }
    // End Method
}
