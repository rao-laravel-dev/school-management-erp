<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Student;
use App\Services\FeeVoucherService;
use Illuminate\Http\Request;

// Student Ledger (T347): read-only fee statement of any student (all years, left / inactive / deleted too)
class StudentLedgerController extends Controller
{
    // Search page; with ?student_id= (and optional ?academic_year_id=) it shows that student's statement
    public function index(Request $request)
    {
        $request->validate([
            'student_id'       => 'nullable|integer|exists:students,id',
            'academic_year_id' => 'nullable|integer|exists:academic_years,id',
        ]);

        $years       = AcademicYear::orderByDesc('start_date')->get();
        $student     = null;
        $enrollment  = null;
        $statement   = null;
        $yearId      = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;

        if ($request->filled('student_id')) {
            // withTrashed: a deleted student's ledger must still open
            $student = Student::withTrashed()
                ->with(['parent' => fn($p) => $p->withTrashed()])
                ->findOrFail($request->student_id);

            $enrollment = $this->lastEnrollments([$student->id])->get($student->id);
            $statement  = app(FeeVoucherService::class)->statement($student->id, $yearId);
        }

        return view('admin.student_ledger.index', compact('years', 'student', 'enrollment', 'statement', 'yearId'));
    }
    // End Method

    // AJAX (Select2): any student, no status / session filter, deleted students included
    public function search(Request $request)
    {
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 50);
        if (mb_strlen($q) < 2) {
            return response()->json(['results' => []]);
        }

        $like = '%' . addcslashes($q, '\\%_') . '%';

        $students = Student::withTrashed()
            ->with(['parent' => fn($p) => $p->withTrashed()])
            ->where(function ($w) use ($like) {
                $w->where('admission_no', 'like', $like)
                    ->orWhere('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhereRaw("CONCAT(first_name, ' ', COALESCE(last_name, '')) like ?", [$like])
                    ->orWhereHas('parent', function ($p) use ($like) {
                        $p->withTrashed()->where(function ($x) use ($like) {
                            $x->where('father_name', 'like', $like)
                                ->orWhere('father_phone', 'like', $like)
                                ->orWhere('mother_phone', 'like', $like)
                                ->orWhere('guardian_phone', 'like', $like)
                                ->orWhere('father_cnic', 'like', $like)
                                ->orWhere('mother_cnic', 'like', $like);
                        });
                    })
                    // roll no belongs to a year, so any old roll no matches
                    ->orWhereHas('enrollments', fn($e) => $e->withTrashed()->where('roll_no', 'like', $like));
            })
            ->orderBy('first_name')
            ->limit(20)
            ->get();

        $enrollments = $this->lastEnrollments($students->pluck('id')->all());

        $results = $students->map(function ($s) use ($enrollments) {
            $e     = $enrollments->get($s->id);
            $class = $e ? trim(($e->schoolClass->name ?? '') . '-' . ($e->section->name ?? ''), '-') : '';
            // Deleted student: no status in the text (the red Deleted badge is shown instead)
            $meta  = trim($class . ($class !== '' && !$s->trashed() ? ', ' : '') . ($s->trashed() ? '' : (Student::STATUS_LABELS[(int) $s->status] ?? '-')));

            return [
                'id'      => $s->id,
                'text'    => $s->admission_no . ' - ' . $s->full_name
                    . ($s->parent && $s->parent->father_name ? ' s/o ' . $s->parent->father_name : '')
                    . ' (' . $meta . ')',
                'deleted' => $s->trashed(),
            ];
        })->values();

        return response()->json(['results' => $results]);
    }
    // End Method

    // Latest enrollment (highest id, deleted ones included) per student, one query for all given ids
    private function lastEnrollments(array $studentIds)
    {
        if (!$studentIds) {
            return collect();
        }

        return Enrollment::withTrashed()
            ->with(['schoolClass', 'section', 'academicYear'])
            ->whereIn('student_id', $studentIds)
            ->orderByDesc('id')
            ->get()
            ->unique('student_id')
            ->keyBy('student_id');
    }
}
