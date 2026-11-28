<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Http\Requests\FeeDefaulterRequest;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\SiteSetting;
use App\Models\Student;
use App\Services\FeeVoucherService;
use App\Traits\Exportable;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

// Fee Defaulters report (T352): students with overdue fees. Same numbers as the Student Ledger Defaulter badge and the
// Collect Fees Previous Dues badge (FeeVoucherService::overdue()), calculated for all students at once (overdueMany()).
class FeeDefaulterController extends Controller
{
    use Exportable;

    // Status dropdown value => students.status values
    private const STATUS_MAP = [
        'active_left' => [Student::STATUS_ACTIVE, Student::STATUS_LEFT],
        'active'      => [Student::STATUS_ACTIVE],
        'left'        => [Student::STATUS_LEFT],
        'inactive'    => [Student::STATUS_INACTIVE],
    ];

    private const STATUS_TEXT = [
        'active_left' => 'Active + School Left',
        'active'      => 'Active',
        'left'        => 'School Left',
        'inactive'    => 'Inactive',
    ];

    public function index(FeeDefaulterRequest $request)
    {
        $data = $this->reportData($request);

        $schoolClasses = SchoolClass::where('status', 1)->orderBy('numeric_name')->get();
        $sections      = collect();
        if ($data['filters']['class_id']) {
            $class    = SchoolClass::find($data['filters']['class_id']);
            $sections = $class ? $class->mappedSections()->where('school_class_section.status', 1)->get() : collect();
        }

        $years  = AcademicYear::orderByDesc('start_date')->get();
        $months = $this->monthOptions($data['year']);

        return view('admin.fee_defaulters.index', $data + compact('schoolClasses', 'sections', 'years', 'months'));
    }
    // End Method

    // AJAX: class change -> sections (own route, so the page does not depend on the Collect Fees permission)
    public function getSections($classId)
    {
        $class = SchoolClass::findOrFail($classId);

        return response()->json(
            $class->mappedSections()->where('school_class_section.status', 1)->get(['sections.id', 'sections.name'])
        );
    }
    // End Method

    // Browser print (A4 landscape)
    public function print(FeeDefaulterRequest $request)
    {
        $data        = $this->reportData($request);
        $siteSetting = SiteSetting::current();

        return view('admin.fee_defaulters.print', $data + compact('siteSetting'));
    }
    // End Method

    public function pdf(FeeDefaulterRequest $request)
    {
        $data        = $this->reportData($request);
        $siteSetting = SiteSetting::current();
        $logoPath    = $this->resolveLogoPath();

        try {
            return Pdf::loadView('admin.fee_defaulters.pdf', $data + compact('siteSetting', 'logoPath'))
                ->setPaper('a4', 'landscape')
                ->setOption(['enable_font_subsetting' => true])
                ->download('fee_defaulters_' . now()->format('Y-m-d') . '.pdf');
        } finally {
            $this->cleanupLogo($logoPath);
        }
    }
    // End Method

    // Excel: GenericExport via Exportable (school header comes from the export class), totals row at the end
    public function excel(FeeDefaulterRequest $request)
    {
        $data = $this->reportData($request);

        $rows = [];
        foreach ($data['rows'] as $r) {
            $rows[] = [
                $r['admission_no'],
                $r['name'],
                $r['roll_no'],
                $r['class_section'],
                $r['months'],
                $r['month_text'],
                $r['balance'],
                $r['late_fee'],
                $r['total'],
                $r['last_payment'] ? $r['last_payment']->format('d-m-Y') : '',
                $r['phone'],
            ];
        }
        $rows[] = ['', 'Totals (' . count($data['rows']) . ' students)', '', '', '', '', $data['totals']['balance'], $data['totals']['late_fee'], $data['totals']['total'], '', ''];

        return $this->exportToExcel(
            $rows,
            ['Admission No', 'Name', 'Roll No', 'Class-Section', 'Months Due', 'Due Months', 'Amount Due', 'Late Fee', 'Total', 'Last Payment', 'Parent Phone'],
            'Fee Defaulters - ' . $data['filterText'],
            'fee_defaulters'
        );
    }
    // End Method

    /**
     * One filter -> one result for page, print, PDF and Excel. Fixed number of queries (does not grow with students):
     * candidates (1) + overdueMany (1 per 1000 ids + 2 late fee) + students (1) + parents (1) + enrollments (1+2) + last payment (1) + cards (1).
     */
    private function reportData(FeeDefaulterRequest $request): array
    {
        $currentYearId = $this->getActiveSessionId();
        $yearId        = $request->filled('academic_year_id') ? (int) $request->academic_year_id : $currentYearId;
        $classId       = $request->filled('class_id') ? (int) $request->class_id : null;
        $sectionId     = $request->filled('section_id') ? (int) $request->section_id : null;
        $month         = $request->filled('month') ? $request->month : null;
        $statusKey     = $request->filled('status') ? $request->status : 'active_left';

        // Students of the selected year / class / section / status (deleted students are left out)
        $enrollmentScope = function ($q) use ($yearId, $currentYearId, $classId, $sectionId) {
            if ($yearId && $yearId === (int) $currentYearId) {
                // Current year: same as Collect Fees (promotion gap classes still sit in the previous year)
                $q->where(fn($w) => AcademicYear::whereCurrentOrGap($w));
            } elseif ($yearId) {
                $q->where('academic_year_id', $yearId);
            }
            if ($classId) {
                $q->where('class_id', $classId);
            }
            if ($sectionId) {
                $q->where('section_id', $sectionId);
            }
        };

        $scopedStudents = fn() => Student::query()
            ->whereIn('status', self::STATUS_MAP[$statusKey])
            ->whereHas('enrollments', $enrollmentScope);

        // A fee row belongs to a month (period, else the due date's month) = FeeVoucherService::monthOf()
        $monthMatch = fn($q, string $m) => $q->whereRaw("(student_fees.period = ? OR (student_fees.period IS NULL AND DATE_FORMAT(student_fees.due_date, '%Y-%m') = ?))", [$m, $m]);

        // Only students with at least one overdue row can have dues or a late fee
        $candidateIds = $scopedStudents()
            ->whereExists(function ($q) use ($month, $monthMatch) {
                $q->select(DB::raw(1))
                    ->from('student_fees')
                    ->whereColumn('student_fees.student_id', 'students.id')
                    ->whereIn('student_fees.status', ['unpaid', 'partial'])
                    ->whereDate('student_fees.due_date', '<', today());
                if ($month) {
                    $monthMatch($q, $month);
                }
            })
            ->pluck('students.id')
            ->all();

        $dues = app(FeeVoucherService::class)->overdueMany($candidateIds, $month);
        $ids  = $dues->keys()->all();

        $students = $ids
            ? Student::with('parent:id,father_name,father_phone,mother_phone,guardian_phone')->whereIn('id', $ids)->get()->keyBy('id')
            : collect();

        $enrollments = $ids
            ? Enrollment::with(['schoolClass', 'section'])
                ->whereIn('student_id', $ids)
                ->where($enrollmentScope)
                ->orderByDesc('id')
                ->get()
                ->unique('student_id')
                ->keyBy('student_id')
            : collect();

        $lastPaid = $ids
            ? DB::table('transactions')
                ->join('student_fees', 'student_fees.id', '=', 'transactions.student_fee_id')
                ->where('transactions.category', 'fee')
                ->whereIn('student_fees.student_id', $ids)
                ->groupBy('student_fees.student_id')
                ->selectRaw('student_fees.student_id as sid, MAX(transactions.transaction_date) as last_paid')
                ->pluck('last_paid', 'sid')
            : collect();

        $rows = [];
        foreach ($dues as $studentId => $due) {
            $student    = $students->get($studentId);
            $enrollment = $enrollments->get($studentId);
            if (!$student) {
                continue;
            }

            $parent = $student->parent;
            $rows[] = [
                'id'            => $student->id,
                'name'          => $student->full_name,
                'admission_no'  => $student->admission_no,
                'photo_url'     => $student->photo_url,
                'roll_no'       => $enrollment ? $enrollment->roll_no : '',
                'class_section' => $enrollment ? trim(($enrollment->schoolClass->name ?? '-') . ' - ' . ($enrollment->section->name ?? '-')) : '-',
                'sort_class'    => $enrollment && $enrollment->schoolClass ? (int) $enrollment->schoolClass->numeric_name : 0,
                'sort_section'  => $enrollment && $enrollment->section ? (string) $enrollment->section->name : '',
                'months'        => $due['months'],
                'month_text'    => collect($due['month_list'])->map(fn($m) => Carbon::parse($m . '-01')->format('M Y'))->implode(', '),
                'balance'       => $due['balance'],
                'late_fee'      => $due['late_fee'],
                'total'         => $due['total'],
                'last_payment'  => $lastPaid->get($studentId) ? Carbon::parse($lastPaid->get($studentId)) : null,
                'phone'         => $parent ? ($parent->father_phone ?: ($parent->guardian_phone ?: ($parent->mother_phone ?: ''))) : '',
            ];
        }

        $rows = collect($rows)
            ->sortBy([['sort_class', 'asc'], ['sort_section', 'asc'], [fn($a, $b) => (int) $a['roll_no'] <=> (int) $b['roll_no']]])
            ->values()
            ->all();

        // "Unpaid this month" card: selected month, else the current month. Not limited to overdue rows.
        $cardMonth  = $month ?: now()->format('Y-m');
        $unpaidRows = DB::table('student_fees')
            ->whereIn('student_id', $scopedStudents()->select('students.id'))
            ->whereIn('status', ['unpaid', 'partial'])
            ->whereRaw('(amount - discount - paid_amount) > 0');
        $monthMatch($unpaidRows, $cardMonth);
        $unpaid = $unpaidRows
            ->selectRaw('COALESCE(SUM(amount - discount - paid_amount), 0) as amount, COUNT(DISTINCT student_id) as students')
            ->first();

        // Sparkline of the "Unpaid" card: pending unpaid fees per month, last 12 months till this month (one grouped query)
        $unpaidByMonth = DB::table('student_fees')
            ->whereIn('student_id', $scopedStudents()->select('students.id'))
            ->whereIn('status', ['unpaid', 'partial'])
            ->whereRaw('(amount - discount - paid_amount) > 0')
            ->selectRaw("COALESCE(period, DATE_FORMAT(due_date, '%Y-%m')) as ym, SUM(amount - discount - paid_amount) as amount")
            ->groupBy('ym')
            ->pluck('amount', 'ym')
            ->filter(fn($v, $ym) => $ym <= now()->format('Y-m'))
            ->sortKeys()
            ->take(-12);

        $collection = collect($rows);

        // Sparklines of the other cards come from the list itself: per class (per section when one class is selected)
        $byGroup = $collection->groupBy(fn($r) => $classId ? $r['class_section'] : trim(explode(' - ', $r['class_section'])[0]));
        $byMonths = $collection->groupBy(fn($r) => min($r['months'], 5))->sortKeys();

        $totals     = [
            'balance'  => round($collection->sum('balance'), 2),
            'late_fee' => round($collection->sum('late_fee'), 2),
            'total'    => round($collection->sum('total'), 2),
        ];
        $cards = [
            'defaulters'     => count($rows),
            'outstanding'    => $totals['total'],
            'unpaid_amount'  => round((float) $unpaid->amount, 2),
            'unpaid_students' => (int) $unpaid->students,
            'unpaid_month'   => Carbon::parse($cardMonth . '-01')->format('M Y'),
            'over_one_month' => $collection->where('months', '>', 1)->count(),
            // ApexCharts sparklines (labels + data) for the stat cards
            'spark'          => [
                'defaulters'  => ['labels' => $byGroup->keys()->values()->all(), 'data' => $byGroup->map->count()->values()->all()],
                'outstanding' => ['labels' => $byGroup->keys()->values()->all(), 'data' => $byGroup->map(fn($g) => round($g->sum('total'), 2))->values()->all()],
                'unpaid'      => ['labels' => $unpaidByMonth->keys()->map(fn($m) => Carbon::parse($m . '-01')->format('M Y'))->values()->all(), 'data' => $unpaidByMonth->map(fn($v) => round((float) $v, 2))->values()->all()],
                'months'      => ['labels' => $byMonths->keys()->map(fn($m) => $m >= 5 ? '5+ months' : $m . ' month(s)')->values()->all(), 'data' => $byMonths->map->count()->values()->all()],
            ],
        ];

        $year    = $yearId ? AcademicYear::find($yearId) : null;
        $class   = $classId ? SchoolClass::find($classId) : null;
        $section = $sectionId ? Section::find($sectionId) : null;

        $filterText = 'Year: ' . ($year ? $year->name : 'All')
            . ' | Class: ' . ($class ? $class->name : 'Whole school') . ($section ? ' - ' . $section->name : '')
            . ' | ' . ($month ? 'Month: ' . Carbon::parse($month . '-01')->format('M Y') : 'All overdue till ' . today()->format('d-m-Y'))
            . ' | Status: ' . self::STATUS_TEXT[$statusKey];

        return [
            'rows'       => $rows,
            'cards'      => $cards,
            'totals'     => $totals,
            'year'       => $year,
            'filterText' => $filterText,
            'filters'    => [
                'academic_year_id' => $yearId,
                'class_id'         => $classId,
                'section_id'       => $sectionId,
                'month'            => $month,
                'status'           => $statusKey,
            ],
        ];
    }
    // End Method

    // Month dropdown: months of the selected year up to today (newest first); a year without dates = last 12 months
    private function monthOptions(?AcademicYear $year): array
    {
        $end   = today()->startOfMonth();
        $start = $end->copy()->subMonths(11);

        if ($year && $year->start_date) {
            $start = $year->start_date->copy()->startOfMonth();
            if ($year->end_date && $year->end_date->copy()->startOfMonth()->lt($end)) {
                $end = $year->end_date->copy()->startOfMonth();
            }
        }

        $options = [];
        for ($d = $end->copy(); $d->gte($start); $d->subMonth()) {
            $options[$d->format('Y-m')] = $d->format('F Y');
        }

        return $options;
    }
}
