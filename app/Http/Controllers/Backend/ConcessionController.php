<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Http\Requests\ConcessionRequest;
use App\Models\AcademicYear;
use App\Models\DiscountPolicy;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\SiteSetting;
use App\Models\Student;
use App\Services\DiscountService;
use Illuminate\Support\Facades\DB;

// Concessions report: students who hold a discount (student_discounts) and the discount really given
// (student_fees.discount, saved when the fee row was made). Read-only, no table of its own.
class ConcessionController extends Controller
{
    // Month of a fee row = period, else the month of its due date (same rule as Fee Defaulters)
    private const MONTH_EXPR = "COALESCE(student_fees.period, DATE_FORMAT(student_fees.due_date, '%Y-%m'))";

    // Type label shown next to a policy name (badge text; no Type filter any more)
    private const TYPE_TEXT = [
        'sibling'     => 'Sibling',
        'scholarship' => 'Scholarship',
        'category'    => 'Category',
        'other'       => 'Other',
    ];

    // Page shell: filter bar + cards. The list itself comes from data() (DataTables server-side)
    public function index(ConcessionRequest $request)
    {
        $filters = $this->listFilters($request);
        $cards   = $this->cards($filters);

        $schoolClasses = SchoolClass::where('status', 1)->orderBy('numeric_name')->get();
        $sections      = collect();
        if ($filters['class_id']) {
            $class    = SchoolClass::find($filters['class_id']);
            $sections = $class ? $class->mappedSections()->where('school_class_section.status', 1)->get() : collect();
        }

        $years    = AcademicYear::orderByDesc('start_date')->get();
        $policies = DiscountPolicy::orderBy('name')->get(['id', 'name', 'status']);

        return view('admin.concessions.index', [
            'cards'         => $cards,
            'filters'       => $filters,
            'schoolClasses' => $schoolClasses,
            'sections'      => $sections,
            'years'         => $years,
            'policies'      => $policies,
        ]);
    }
    // End Method

    // DataTables server-side source: filter bar (same baseQuery) + DataTables paging / search box / ordering
    public function data(ConcessionRequest $request)
    {
        $filters = $this->listFilters($request, trim((string) $request->input('search.value', '')));

        // recordsTotal = rows of the filter bar, recordsFiltered = also matching the search box
        $recordsTotal    = $this->baseQuery(['search' => ''] + $filters)->count();
        $recordsFiltered = $filters['search'] === '' ? $recordsTotal : $this->baseQuery($filters)->count();

        $query = $this->listQuery($filters);

        // Ordering: only whitelisted columns (DataTables sends the column `data` name); default = name
        $columnIndex = $request->input('order.0.column');
        $columnKey   = $columnIndex !== null ? $request->input('columns.' . (int) $columnIndex . '.data') : null;
        $dir         = $request->input('order.0.dir') === 'desc' ? 'desc' : 'asc';

        if ($columnKey === 'given') {
            $query->orderBy('given', $dir);
        } elseif ($columnKey === 'months') {
            $query->orderBy('given_months', $dir);
        } else {
            $query->orderByRaw("CONCAT(students.first_name, ' ', students.last_name) " . ($columnKey === 'name' ? $dir : 'asc'));
        }
        $query->orderBy('students.id'); // stable order inside equal values

        $start  = max(0, (int) $request->input('start', 0));
        $length = (int) $request->input('length', 50);
        if ($length < 1 || $length > 200) {
            $length = 50;
        }

        $students = $query->offset($start)->limit($length)->get();

        $rows = $this->reportRows($students, $filters);

        $response = [
            'draw'            => (int) $request->input('draw'),
            'recordsTotal'    => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data'            => $rows,
        ];

        // Cards only when the filter bar changed (the page asks with with_cards=1), not on every page / sort / search draw
        if ($request->boolean('with_cards')) {
            $response['cards'] = $this->cards(['search' => ''] + $filters);
        }

        return response()->json($response);
    }
    // End Method

    // AJAX: class change -> sections (own route, so the page does not depend on another module's permission)
    public function getSections($classId)
    {
        $class = SchoolClass::findOrFail($classId);

        return response()->json(
            $class->mappedSections()->where('school_class_section.status', 1)->get(['sections.id', 'sections.name'])
        );
    }
    // End Method

    // Students of the filter with the per-student columns (given, given_months) + discounts; no ordering, no paging
    private function listQuery(array $filters)
    {
        [$from, $to] = $this->monthBounds($filters);

        $query = $this->baseQuery($filters)
            ->select(['students.id', 'students.first_name', 'students.last_name', 'students.admission_no'])
            ->addSelect([
                'given'        => $this->givenSub('COALESCE(SUM(student_fees.discount), 0)', $from, $to),
                'given_months' => $this->givenSub('COUNT(DISTINCT ' . self::MONTH_EXPR . ')', $from, $to),
                'waived'       => $this->waivedSub($from, $to), // concession given at Collect Fees (transactions.discount)
            ])
            ->with(['discounts' => function ($q) {
                $q->where('status', 1)->with('discountPolicy:id,name,policy_type,category_id,discount_type,discount_value,status');
            }]);

        return $query;
    }
    // End Method

    // One list row per student (page list and print share it, so the print = the filtered list). Enrollments + policies: no N+1.
    private function reportRows($students, array $filters): array
    {
        // Class-section + roll no of this page students in one query (selected year first, else the latest enrollment)
        $studentIds  = $students->pluck('id')->all();
        $enrollments = $studentIds
            ? Enrollment::with(['schoolClass:id,name', 'section:id,name'])->whereIn('student_id', $studentIds)->orderByDesc('id')->get()->groupBy('student_id')
            : collect();

        $service       = app(DiscountService::class);
        $scholarshipId = $service->scholarshipCategoryId();

        $rows = [];
        foreach ($students as $s) {
            $list = $enrollments->get($s->id, collect());
            $e    = $list->firstWhere('academic_year_id', $filters['academic_year_id']) ?: $list->first();

            $policyRows = [];
            foreach ($s->discounts as $sd) {
                $p = $sd->discountPolicy;
                if (!$p) {
                    continue;
                }

                if ($p->policy_type === 'sibling') {
                    $type = self::TYPE_TEXT['sibling'];
                } elseif ($service->isScholarship($p, $scholarshipId)) {
                    $type = self::TYPE_TEXT['scholarship'];
                } else {
                    $type = $p->policy_type === 'category' ? self::TYPE_TEXT['category'] : self::TYPE_TEXT['other'];
                }

                // Same value text as the Edit Student discount card: percent, or fixed (per-student amount first)
                $value = $p->discount_type === 'percentage'
                    ? rtrim(rtrim(number_format($p->discount_value, 2), '0'), '.') . '%'
                    : 'Rs ' . number_format((float) ($sd->amount ?: $p->discount_value));

                $policyRows[] = ['name' => $p->name, 'type' => $type, 'value' => $value, 'active' => (bool) $p->status];
            }

            // Active = holds at least one active policy; Policy off = holds policies but all switched off;
            // Removed = no discount assigned any more (discount already given stays in the fee rows)
            if (!$policyRows) {
                $status = 'removed';
            } elseif (collect($policyRows)->contains('active', true)) {
                $status = 'active';
            } else {
                $status = 'policy_off';
            }

            $given  = round((float) $s->given, 2);
            $months = (int) $s->given_months;

            $rows[] = [
                'id'            => $s->id,
                'name'          => $s->full_name,
                'admission_no'  => $s->admission_no,
                'class_section' => $e ? trim(($e->schoolClass->name ?? '-') . ' - ' . ($e->section->name ?? '-')) : '-',
                'policies'      => $policyRows,
                'monthly'       => number_format($months ? $given / $months : 0, 2),
                'months'        => $months,
                'given'         => number_format($given, 2),
                'given_value'   => $given, // number for the print totals row
                'waived'        => number_format((float) $s->waived, 2),
                'waived_value'  => round((float) $s->waived, 2),
                'status'        => $status,
            ];
        }

        return $rows;
    }
    // End Method

    // Browser print (A4 landscape): every row of the filter bar + search box text (q), same rows as the list
    public function print(ConcessionRequest $request)
    {
        $filters = $this->listFilters($request, trim((string) $request->input('q', '')));

        // Ticked rows (ids): the filter bar + search still apply first, ids only narrow it down (nothing outside the filter can print)
        $ids = $request->filled('ids') ? array_map('intval', explode(',', $request->input('ids'))) : [];

        $students = $this->listQuery($filters)
            ->when($ids, fn($q) => $q->whereIn('students.id', $ids))
            ->orderByRaw("CONCAT(students.first_name, ' ', students.last_name) asc")
            ->orderBy('students.id')
            ->get();

        $rows   = $this->reportRows($students, $filters);
        $totals = [
            'students' => count($rows),
            'given'    => round(collect($rows)->sum('given_value'), 2),
            'waived'   => round(collect($rows)->sum('waived_value'), 2),
        ];

        $year    = $filters['academic_year_id'] ? AcademicYear::find($filters['academic_year_id']) : null;
        $class   = $filters['class_id'] ? SchoolClass::find($filters['class_id']) : null;
        $section = $filters['section_id'] ? Section::find($filters['section_id']) : null;
        $policy  = $filters['discount_policy_id'] ? DiscountPolicy::find($filters['discount_policy_id']) : null;

        $filterText = 'Year: ' . ($year ? $year->name : 'All')
            . ' | Class: ' . ($class ? $class->name : 'Whole school') . ($section ? ' - ' . $section->name : '')
            . ' | Policy: ' . ($policy ? $policy->name : 'All')
            . ($filters['search'] !== '' ? ' | Search: ' . $filters['search'] : '')
            . ($ids ? ' | Selected students only' : '');

        $siteSetting = SiteSetting::current();

        return view('admin.concessions.print', compact('rows', 'totals', 'filterText', 'siteSetting'));
    }
    // End Method

    // One normalized filter array for page, data and print (year defaults to the current session)
    private function listFilters(ConcessionRequest $request, string $search = ''): array
    {
        return [
            'academic_year_id'   => $request->filled('academic_year_id') ? (int) $request->academic_year_id : $this->getActiveSessionId(),
            'class_id'           => $request->filled('class_id') ? (int) $request->class_id : null,
            'section_id'         => $request->filled('section_id') ? (int) $request->section_id : null,
            'discount_policy_id' => $request->filled('discount_policy_id') ? (int) $request->discount_policy_id : null,
            'search'             => $search,
        ];
    }

    // Period of "given" = the whole selected session (null = no limit when the year has no dates)
    private function monthBounds(array $f): array
    {
        $year = $f['academic_year_id'] ? AcademicYear::find($f['academic_year_id']) : null;

        $from = $year && $year->start_date ? $year->start_date->format('Y-m') : null;
        $to   = $year && $year->end_date ? $year->end_date->format('Y-m') : null;

        return [$from, $to];
    }

    // Fee rows that carry a discount inside the period (excluded rows are never counted)
    private function givenScope($q, ?string $from, ?string $to)
    {
        $q->where('student_fees.status', '!=', 'excluded')->where('student_fees.discount', '>', 0);

        if ($from) {
            $q->whereRaw(self::MONTH_EXPR . ' >= ?', [$from]);
        }
        if ($to) {
            $q->whereRaw(self::MONTH_EXPR . ' <= ?', [$to]);
        }

        return $q;
    }

    // Per-student aggregate of the discounted fee rows (one correlated subquery per column, no N+1)
    private function givenSub(string $select, ?string $from, ?string $to)
    {
        $q = DB::table('student_fees')->selectRaw($select)->whereColumn('student_fees.student_id', 'students.id');

        return $this->givenScope($q, $from, $to);
    }

    // Concession given at collection per student (transactions.discount of the student's non-excluded fee rows in the period)
    private function waivedSub(?string $from, ?string $to)
    {
        $q = DB::table('transactions')
            ->join('student_fees', 'student_fees.id', '=', 'transactions.student_fee_id')
            ->selectRaw('COALESCE(SUM(transactions.discount), 0)')
            ->whereColumn('student_fees.student_id', 'students.id')
            ->where('transactions.discount', '>', 0)
            ->where('student_fees.status', '!=', 'excluded');

        if ($from) {
            $q->whereRaw(self::MONTH_EXPR . ' >= ?', [$from]);
        }
        if ($to) {
            $q->whereRaw(self::MONTH_EXPR . ' <= ?', [$to]);
        }

        return $q;
    }

    // Students of the filter (no select, no ordering: callers add them). Trashed students are left out (SoftDeletes).
    private function baseQuery(array $f)
    {
        $currentYearId = $this->getActiveSessionId();
        $yearId        = $f['academic_year_id'];
        [$from, $to]   = $this->monthBounds($f);

        $query = Student::query();

        // Class / section / year: same enrollment scope as Fee Vouchers (current year includes promotion gap classes)
        $query->whereHas('enrollments', function ($q) use ($f, $yearId, $currentYearId) {
            if ($yearId && (int) $yearId === (int) $currentYearId) {
                $q->where(fn($w) => AcademicYear::whereCurrentOrGap($w));
            } elseif ($yearId) {
                $q->where('academic_year_id', $yearId);
            }
            if ($f['class_id']) {
                $q->where('class_id', $f['class_id']);
            }
            if ($f['section_id']) {
                $q->where('section_id', $f['section_id']);
            }
        });

        $givenExists = function ($sub) use ($from, $to) {
            $sub->select(DB::raw(1))->from('student_fees')->whereColumn('student_fees.student_id', 'students.id');
            $this->givenScope($sub, $from, $to);
        };

        // Listed = holds a discount now (student_discounts row) OR got a discount in the session (a removed discount stays visible)
        $waivedExists = function ($sub) use ($from, $to) {
            $sub->select(DB::raw(1))->from('transactions')
                ->join('student_fees', 'student_fees.id', '=', 'transactions.student_fee_id')
                ->whereColumn('student_fees.student_id', 'students.id')
                ->where('transactions.discount', '>', 0)
                ->where('student_fees.status', '!=', 'excluded');
            if ($from) {
                $sub->whereRaw(self::MONTH_EXPR . ' >= ?', [$from]);
            }
            if ($to) {
                $sub->whereRaw(self::MONTH_EXPR . ' <= ?', [$to]);
            }
        };

        $query->where(function ($w) use ($givenExists, $waivedExists) {
            $w->whereHas('discounts', fn($d) => $d->where('status', 1))->orWhereExists($givenExists)->orWhereExists($waivedExists);
        });

        // Policy filter: students who hold that policy now
        if ($f['discount_policy_id']) {
            $query->whereHas('discounts', fn($d) => $d->where('status', 1)->where('discount_policy_id', $f['discount_policy_id']));
        }

        // Search: student name, admission no
        if ($f['search'] !== '') {
            $like = '%' . addcslashes($f['search'], '%_\\') . '%';

            $query->where(function ($x) use ($like) {
                $x->where('students.first_name', 'like', $like)
                    ->orWhere('students.last_name', 'like', $like)
                    ->orWhereRaw("CONCAT(students.first_name, ' ', students.last_name) like ?", [$like])
                    ->orWhere('students.admission_no', 'like', $like);
            });
        }

        return $query;
    }

    // Card numbers of the filter bar (ignores the search box), 3 aggregate queries
    private function cards(array $f): array
    {
        [$from, $to] = $this->monthBounds($f);
        $ids         = fn() => $this->baseQuery(['search' => ''] + $f)->select('students.id');

        $students = $this->baseQuery(['search' => ''] + $f)->count();

        $given = $this->givenScope(DB::table('student_fees')->whereIn('student_fees.student_id', $ids()), $from, $to)
            ->sum('student_fees.discount');

        // Policy held by the most students of the list (active assignments only)
        $top = DB::table('student_discounts')
            ->join('discount_policies', 'discount_policies.id', '=', 'student_discounts.discount_policy_id')
            ->where('student_discounts.status', 1)
            ->whereIn('student_discounts.student_id', $ids())
            ->groupBy('discount_policies.id', 'discount_policies.name')
            ->selectRaw('discount_policies.name as name, COUNT(*) as students')
            ->orderByDesc('students')
            ->orderBy('name')
            ->first();

        return [
            'students'     => $students,
            'given'        => round((float) $given, 2),
            'avg'          => $students ? round((float) $given / $students, 2) : 0,
            'top_name'     => $top ? $top->name : '-',
            'top_students' => $top ? (int) $top->students : 0,
        ];
    }
}
