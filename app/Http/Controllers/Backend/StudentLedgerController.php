<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Certificate;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\StudentFees;
use Carbon\Carbon;
use App\Models\SiteSetting;
use App\Services\FeeVoucherService;
use App\Traits\Exportable;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

// Student Ledger (T347): read-only fee statement of any student (all years, left / inactive / deleted too)
class StudentLedgerController extends Controller
{
    use Exportable;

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
            $header     = $this->ledgerHeader($student, $enrollment); // T358: admission date, status date, Defaulter / Clear
        }

        // old: compact('years', 'student', 'enrollment', 'statement', 'yearId')
        $header = $header ?? null;
        return view('admin.student_ledger.index', compact('years', 'student', 'enrollment', 'statement', 'yearId', 'header'));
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

    // Round 2: browser print (A4 portrait)
    public function print(Request $request, int $studentId)
    {
        [$student, $enrollment, $statement] = $this->exportData($request, $studentId);

        $siteSetting = SiteSetting::current();

        $header      = $this->ledgerHeader($student, $enrollment);

        // old: compact('student', 'enrollment', 'statement', 'siteSetting')
        return view('admin.student_ledger.print', compact('student', 'enrollment', 'statement', 'siteSetting', 'header'));
    }
    // End Method

    public function pdf(Request $request, int $studentId)
    {
        [$student, $enrollment, $statement] = $this->exportData($request, $studentId);

        $siteSetting = SiteSetting::current();
        $logoPath    = $this->resolveLogoPath();
        $header      = $this->ledgerHeader($student, $enrollment);

        try {
            // old: compact('student', 'enrollment', 'statement', 'siteSetting', 'logoPath')
            return Pdf::loadView('admin.student_ledger.pdf', compact('student', 'enrollment', 'statement', 'siteSetting', 'logoPath', 'header'))
                ->setPaper('a4', 'portrait')
                ->download('student_ledger_' . $student->admission_no . '_' . now()->format('Y-m-d') . '.pdf');
        } finally {
            $this->cleanupLogo($logoPath);
        }
    }
    // End Method

    // Excel: GenericExport via Exportable (no own Export class). Excluded rows: "(Excluded)" + blank balance; pending late fee: "(Pending)"
    public function excel(Request $request, int $studentId)
    {
        [$student, $enrollment, $statement] = $this->exportData($request, $studentId);

        $rows = [];
        if ($statement['opening'] !== null) {
            $rows[] = ['', 'Opening Balance', '', '', '', $statement['opening']];
        }
        foreach ($statement['rows'] as $r) {
            $rows[] = [
                \Carbon\Carbon::parse($r->date)->format('d-m-Y'),
                $r->description . ($r->excluded ? ' (Excluded)' : ($r->type === 'pending_late' ? ' (Pending)' : '')),
                $r->amount > 0 ? $r->amount : '',
                $r->discount > 0 ? $r->discount : '',
                $r->paid > 0 ? $r->paid : '',
                $r->balance === null ? '' : $r->balance,
            ];
        }
        $rows[] = ['', 'Totals', $statement['totals']['amount'], $statement['totals']['discount'], $statement['totals']['paid'], $statement['totals']['closing']];

        $title = 'Student Ledger - ' . $student->full_name . ' (' . $student->admission_no . ')'
            . ($statement['year'] ? ' - ' . $statement['year']->name : '');

        return $this->exportToExcel($rows, ['Date', 'Description', 'Amount', 'Discount', 'Paid', 'Balance'], $title, 'student_ledger_' . $student->admission_no, [], false);
    }
    // End Method

    // Shared by print / pdf / excel: validated year, trashed student allowed, same statement() as the page
    private function exportData(Request $request, int $studentId): array
    {
        $request->validate(['academic_year_id' => 'nullable|integer|exists:academic_years,id']);

        $yearId  = $request->filled('academic_year_id') ? (int) $request->academic_year_id : null;
        $student = Student::withTrashed()
            ->with(['parent' => fn($p) => $p->withTrashed()])
            ->findOrFail($studentId);

        return [
            $student,
            $this->lastEnrollments([$student->id])->get($student->id),
            app(FeeVoucherService::class)->statement($student->id, $yearId),
        ];
    }
    // End Method

    // T358: ledger header extras (page, print, PDF share this).
    // - admission_date: students.admission_date.
    // - status date: School Left = issued School Leaving certificate fields.leaving_date (fallback issue_date); Passed Out = updated_at of the
    //   Passed Out enrollment (no dedicated column); Inactive = students.updated_at (no dedicated column, approximate); Deleted = deleted_at.
    // - defaulter: same rule as Collect Fees (report): fee rows unpaid / partial with due_date before today, pending = amount - discount - paid_amount.
    //   Months = distinct fee month (FeeVoucherService::monthOf). Not filtered by the year select (it is the student's current standing).
    private function ledgerHeader(Student $student, $enrollment): array
    {
        $statusLabel = null;
        $statusDate  = null;
        $approx      = false;

        if ($student->trashed()) {
            $statusLabel = 'Deleted on';
            $statusDate  = $student->deleted_at;
        } elseif ((int) $student->status === Student::STATUS_LEFT) {
            $slc = Certificate::where('student_id', $student->id)
                ->where('type', 'school_leaving')
                ->where('status', Certificate::STATUS_ISSUED)
                ->latest('id')
                ->first();
            $leaving     = $slc ? (($slc->fields['leaving_date'] ?? null) ?: $slc->issue_date) : null;
            $statusLabel = 'School Left on';
            $statusDate  = $leaving ?: $student->updated_at;
            $approx      = !$leaving;
        } elseif ($enrollment && (int) $enrollment->enroll_status === 5) {
            $statusLabel = 'Passed Out on';
            $statusDate  = $enrollment->updated_at;
            $approx      = true;
        } elseif ((int) $student->status === Student::STATUS_INACTIVE) {
            $statusLabel = 'Inactive since';
            $statusDate  = $student->updated_at;
            $approx      = true;
        }

        $service = app(FeeVoucherService::class);
        // old (unused now, FeeVoucherService::overdue() is the shared rule):
        // $overdue = StudentFees::where('student_id', $student->id)
        //     ->whereIn('status', ['unpaid', 'partial'])
        //     ->whereDate('due_date', '<', today())
        //     ->get()
        //     ->filter(fn($f) => ($f->amount - $f->discount - $f->paid_amount) > 0);

        // Same rule as the Collect Fees Previous Dues badge (one shared method, incl. pending late fee)
        $due = $service->overdue($student->id);

        return [
            'admission_date'  => $student->admission_date ? Carbon::parse($student->admission_date) : null,
            'status_label'    => $statusLabel,
            'status_date'     => $statusDate ? Carbon::parse($statusDate) : null,
            'status_approx'   => $approx,
            // old: 'defaulter' => $overdue->isNotEmpty(), 'overdue_months' => distinct monthOf of $overdue, 'overdue_amount' => $overdue sum (no late fee)
            'defaulter'       => $due['total'] > 0,
            'overdue_months'  => $due['months'],
            'overdue_amount'  => $due['total'],
        ];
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
