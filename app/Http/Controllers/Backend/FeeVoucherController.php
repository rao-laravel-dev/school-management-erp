<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Http\Requests\BulkFeeVoucherRequest;
use App\Http\Requests\FeeVoucherFilterRequest;
use App\Http\Requests\GenerateFeeVoucherRequest;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\FeeVoucher;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Services\BillingNotifier;
use App\Services\FeeVoucherService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FeeVoucherController extends Controller
{
    // One student, one month: create the voucher or regenerate the unpaid / cancelled one
    public function generate(GenerateFeeVoucherRequest $request, Student $student)
    {
        $voucher = app(FeeVoucherService::class)->generate($student, $request->month);

        // Parent ko notification sirf pehli dafa banne par (regenerate par nahi, BillingNotifier::NOTIFY_ON_REGENERATE)
        app(BillingNotifier::class)->vouchersGenerated(
            $voucher->wasRecentlyCreated ? [$voucher->id] : [],
            auth()->user(),
            $voucher->wasRecentlyCreated ? [] : [$voucher->id]
        );

        return response()->json([
            'success'    => true,
            'message'    => 'Voucher #' . $voucher->voucher_no . ' is ready.',
            'voucher_id' => $voucher->id,
            'pdf_url'    => route('fees.voucher.pdf', $voucher->id),
        ]);
    }
    // End Method

    // Whole class (or one section): one voucher per student, students that cannot get one are returned in `skipped`
    public function bulk(BulkFeeVoucherRequest $request)
    {
        // Same student scope as the Collect Fees class list (current session, approved students)
        $sessionId    = $this->getActiveSessionId();
        $sessionScope = fn($q) => $q->when($sessionId, fn($q2) => $q2->where(fn($w) => AcademicYear::whereCurrentOrGap($w)));

        $students = Student::where('status', 1)
            ->whereHas('enrollments', function ($q) use ($request, $sessionScope) {
                $sessionScope($q);
                $q->where('class_id', $request->class_id);
                if ($request->section_id) {
                    $q->where('section_id', $request->section_id);
                }
            })
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        $service = app(FeeVoucherService::class);
        $ids     = [];
        $newIds  = []; // pehli dafa bane vouchers (notification ke liye)
        $oldIds  = []; // regenerate hue
        $skipped = [];

        foreach ($students as $student) {
            try {
                $voucher = $service->generate($student, $request->month);
                $ids[]   = $voucher->id;
                if ($voucher->wasRecentlyCreated) {
                    $newIds[] = $voucher->id;
                } else {
                    $oldIds[] = $voucher->id;
                }
            } catch (ValidationException $e) {
                // Paid voucher or nothing payable: reported to the user, not an error
                $skipped[] = [
                    'name'   => $student->full_name . ' (' . $student->admission_no . ')',
                    'reason' => collect($e->errors())->flatten()->first(),
                ];
            }
        }

        // One queued job for the whole batch; one notification per parent
        app(BillingNotifier::class)->vouchersGenerated($newIds, auth()->user(), $oldIds);

        return response()->json([
            'success' => true,
            'message' => count($ids) . ' voucher(s) ready, ' . count($skipped) . ' skipped.',
            'ids'     => $ids,
            'skipped' => $skipped,
            'pdf_url' => $ids ? route('fees.voucher.print', ['ids' => implode(',', $ids)]) : null,
        ]);
    }
    // End Method

    // Print several vouchers in one PDF (one voucher per page); cancelled ones are left out
    public function print(Request $request)
    {
        $request->validate(['ids' => ['required', 'regex:/^\d+(,\d+)*$/']]);

        $vouchers = FeeVoucher::whereIn('id', explode(',', $request->ids))
            ->where('status', '!=', 'cancelled')
            ->orderBy('voucher_no')
            ->get();

        abort_if($vouchers->isEmpty(), 404);

        return app(FeeVoucherService::class)->pdf($vouchers)->stream('fee-vouchers.pdf');
    }
    // End Method

    // One voucher PDF (read only, nothing is written)
    public function pdf(FeeVoucher $voucher)
    {
        abort_if($voucher->status === 'cancelled', 404);

        return app(FeeVoucherService::class)->pdf(collect([$voucher]))->stream('fee-voucher-' . $voucher->voucher_no . '.pdf');
    }
    // End Method

    // Manual cancel: a paid voucher can never be cancelled (checked here, not only by hiding the button)
    public function cancel(FeeVoucher $voucher)
    {
        // Re-read under a lock: a payment may have marked it paid a moment ago
        return DB::transaction(function () use ($voucher) {
            $voucher = FeeVoucher::lockForUpdate()->findOrFail($voucher->id);

            if ($voucher->status === 'paid') {
                return response()->json(['success' => false, 'message' => 'A paid voucher cannot be cancelled.'], 422);
            }

            if ($voucher->status === 'cancelled') {
                return response()->json(['success' => false, 'message' => 'This voucher is already cancelled.'], 422);
            }

            $voucher->update(['status' => 'cancelled']);

            return response()->json(['success' => true, 'message' => 'Voucher #' . $voucher->voucher_no . ' cancelled.']);
        });
    }
    // End Method

    // ==========================================
    // FEE VOUCHERS LIST (index + Print these). Single print / regenerate / cancel / generate use the methods above.
    // ==========================================

    // Max vouchers in one PDF (dompdf time / memory); a bigger filter is printed in parts
    private const PRINT_LIMIT = 200;

    // Page shell: filter bar + cards. The list itself comes from data() (DataTables server-side)
    public function index(FeeVoucherFilterRequest $request)
    {
        $filters = $this->listFilters($request);

        // Cards: whole filter bar, ignoring the Status dropdown (so the numbers always add up)
        $cards = $this->voucherCards($filters);

        $schoolClasses = SchoolClass::where('status', 1)->orderBy('numeric_name')->get();
        $sections      = collect();
        if ($filters['class_id']) {
            $class    = SchoolClass::find($filters['class_id']);
            $sections = $class ? $class->mappedSections()->where('school_class_section.status', 1)->get() : collect();
        }

        $years  = AcademicYear::orderByDesc('start_date')->get();
        $year   = $filters['academic_year_id'] ? $years->firstWhere('id', $filters['academic_year_id']) : null;
        $months = $this->voucherMonthOptions($year);

        // 1Bill No column only while 1Bill is enabled in Billing Settings
        $onebillEnabled = (bool) app(FeeVoucherService::class)->onebillSetting();

        return view('admin.fee_vouchers.index', compact(
            'cards', 'filters', 'schoolClasses', 'sections', 'years', 'months', 'onebillEnabled'
        ) + ['printLimit' => self::PRINT_LIMIT, 'currentYearId' => $this->getActiveSessionId()]);
    }
    // End Method

    // DataTables server-side source: filter bar (same filteredQuery) + DataTables paging / search box / ordering
    public function data(FeeVoucherFilterRequest $request)
    {
        // DataTables search box = name, admission no, voucher no, 1Bill no (same search as filteredQuery)
        $filters = $this->listFilters($request, trim((string) $request->input('search.value', '')));

        // recordsTotal = rows of the filter bar, recordsFiltered = also matching the search box
        $recordsTotal    = $this->filteredQuery(['search' => ''] + $filters)->count();
        $recordsFiltered = $filters['search'] === '' ? $recordsTotal : $this->filteredQuery($filters)->count();

        $query = $this->filteredQuery($filters)
            ->select(['fee_vouchers.id', 'voucher_no', 'consumer_no', 'student_id', 'academic_year_id', 'period', 'issue_date', 'due_date', 'amount_before_due', 'amount_after_due', 'status'])
            ->with('student:id,first_name,last_name,admission_no');

        // Ordering: only whitelisted columns (DataTables sends the column `data` name); default = newest month first
        $sortable = [
            'voucher_no'        => 'fee_vouchers.voucher_no',
            'consumer_no'       => 'fee_vouchers.consumer_no',
            'period_label'      => 'fee_vouchers.period',
            'issue_date'        => 'fee_vouchers.issue_date',
            'due_date'          => 'fee_vouchers.due_date',
            'amount_before_due' => 'fee_vouchers.amount_before_due',
            'amount_after_due'  => 'fee_vouchers.amount_after_due',
            'status'            => 'fee_vouchers.status',
        ];
        $columnIndex = $request->input('order.0.column');
        $columnKey   = $columnIndex !== null ? $request->input('columns.' . (int) $columnIndex . '.data') : null;
        $dir         = $request->input('order.0.dir') === 'desc' ? 'desc' : 'asc';

        if ($columnKey === 'name') {
            $query->orderBy(Student::query()->selectRaw("CONCAT(first_name, ' ', last_name)")->whereColumn('students.id', 'fee_vouchers.student_id'), $dir);
        } elseif ($columnKey && isset($sortable[$columnKey])) {
            $query->orderBy($sortable[$columnKey], $dir);
        } else {
            $query->orderByDesc('fee_vouchers.period');
        }
        $query->orderBy('fee_vouchers.voucher_no'); // stable order inside equal values

        $start  = max(0, (int) $request->input('start', 0));
        $length = (int) $request->input('length', 50);
        if ($length < 1 || $length > 200) {
            $length = 50;
        }

        $vouchers = $query->offset($start)->limit($length)->get();

        // Class-section + roll no of this page students in one query (voucher year first, else the latest enrollment)
        $studentIds  = $vouchers->pluck('student_id')->unique()->all();
        $enrollments = $studentIds
            ? Enrollment::with(['schoolClass:id,name', 'section:id,name'])->whereIn('student_id', $studentIds)->orderByDesc('id')->get()->groupBy('student_id')
            : collect();

        $rows = [];
        foreach ($vouchers as $v) {
            $list = $enrollments->get($v->student_id, collect());
            $e    = $list->firstWhere('academic_year_id', $v->academic_year_id) ?: $list->first();

            $rows[] = [
                'id'                => $v->id,
                'voucher_no'        => $v->voucher_no,
                'consumer_no'       => $v->consumer_no ?: '-',
                'period'            => $v->period,
                'period_label'      => Carbon::createFromFormat('Y-m-d', $v->period . '-01')->format('M Y'),
                'student_id'        => $v->student_id,
                'name'              => $v->student ? $v->student->full_name : '-',
                'admission_no'      => $v->student ? $v->student->admission_no : '',
                'roll_no'           => $e ? (string) $e->roll_no : '',
                'class_section'     => $e ? trim(($e->schoolClass->name ?? '-') . ' - ' . ($e->section->name ?? '-')) : '-',
                'issue_date'        => $v->issue_date ? $v->issue_date->format('d-m-Y') : '-',
                'due_date'          => $v->due_date ? $v->due_date->format('d-m-Y') : '-',
                'overdue'           => $v->status === 'unpaid' && $v->due_date && $v->due_date->lt(today()),
                'amount_before_due' => number_format($v->amount_before_due, 2),
                'amount_after_due'  => number_format($v->amount_after_due, 2),
                'status'            => $v->status,
            ];
        }

        // Printable (not cancelled) vouchers of the current filter + search, for the "Print these" button
        if ($filters['status'] === 'cancelled') {
            $printable = 0;
        } elseif ($filters['status'] === 'all') {
            $printable = $recordsFiltered - $this->filteredQuery(['status' => 'cancelled'] + $filters)->count();
        } else {
            $printable = $recordsFiltered;
        }

        $response = [
            'draw'            => (int) $request->input('draw'),
            'recordsTotal'    => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'printable'       => $printable,
            'data'            => $rows,
        ];

        // Cards only when the filter bar changed (the page asks with with_cards=1), not on every page / sort / search draw
        if ($request->boolean('with_cards')) {
            $response['cards'] = $this->voucherCards(['search' => ''] + $filters);
        }

        return response()->json($response);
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

    // Card numbers + sparklines of the filter bar (ignores the Status dropdown and the search box), 2 aggregate queries
    private function voucherCards(array $filters): array
    {
        $today = today()->toDateString();

        $agg = $this->filteredQuery($filters, false)->toBase()
            ->selectRaw("COUNT(*) as total,
                SUM(fee_vouchers.status = 'unpaid') as unpaid_count,
                SUM(fee_vouchers.status = 'paid') as paid_count,
                SUM(fee_vouchers.status = 'cancelled') as cancelled_count,
                COALESCE(SUM(CASE WHEN fee_vouchers.status = 'unpaid' THEN IF(due_date < ?, amount_after_due, amount_before_due) ELSE 0 END), 0) as unpaid_amount,
                COALESCE(SUM(CASE WHEN fee_vouchers.status = 'paid' THEN amount_before_due ELSE 0 END), 0) as paid_amount", [$today])
            ->first();

        $cards = [
            'total'           => (int) $agg->total,
            'unpaid_count'    => (int) $agg->unpaid_count,
            'paid_count'      => (int) $agg->paid_count,
            'cancelled_count' => (int) $agg->cancelled_count,
            'unpaid_amount'   => round((float) $agg->unpaid_amount, 2),
            'paid_amount'     => round((float) $agg->paid_amount, 2),
        ];

        // Sparklines: per month trend (last 12 months), same filter but without the month / status filter
        $byMonth = $this->filteredQuery($filters, false, false)->toBase()
            ->selectRaw("period,
                COUNT(*) as total,
                SUM(fee_vouchers.status = 'cancelled') as cancelled_count,
                COALESCE(SUM(CASE WHEN fee_vouchers.status = 'unpaid' THEN IF(due_date < ?, amount_after_due, amount_before_due) ELSE 0 END), 0) as unpaid_amount,
                COALESCE(SUM(CASE WHEN fee_vouchers.status = 'paid' THEN amount_before_due ELSE 0 END), 0) as paid_amount", [$today])
            ->groupBy('period')
            ->orderByDesc('period')
            ->limit(12)
            ->get()
            ->reverse()
            ->values();

        $labels = $byMonth->map(fn($r) => Carbon::createFromFormat('Y-m-d', $r->period . '-01')->format('M Y'))->all();
        $cards['spark'] = [
            'total'     => ['labels' => $labels, 'data' => $byMonth->map(fn($r) => (int) $r->total)->all()],
            'unpaid'    => ['labels' => $labels, 'data' => $byMonth->map(fn($r) => round((float) $r->unpaid_amount, 2))->all()],
            'paid'      => ['labels' => $labels, 'data' => $byMonth->map(fn($r) => round((float) $r->paid_amount, 2))->all()],
            'cancelled' => ['labels' => $labels, 'data' => $byMonth->map(fn($r) => (int) $r->cancelled_count)->all()],
        ];

        return $cards;
    }

    /* old index(): server-rendered page rows (paginate) + placement + cards + printable + canGenerate, replaced by the DataTables source above (data() + voucherCards())
    public function index(FeeVoucherFilterRequest $request)
    {
        $filters = $this->listFilters($request);
        $perPage = $request->filled('per_page') ? (int) $request->per_page : 50;

        // Page rows only (server-side paging): thousands of vouchers never reach the browser
        $vouchers = $this->filteredQuery($filters)
            ->select(['fee_vouchers.id', 'voucher_no', 'consumer_no', 'student_id', 'academic_year_id', 'period', 'issue_date', 'due_date', 'amount_before_due', 'amount_after_due', 'status'])
            ->with('student:id,first_name,last_name,admission_no')
            ->orderByDesc('period')
            ->orderBy('voucher_no')
            ->paginate($perPage)
            ->withQueryString();

        // Class-section + roll no of the page students in one query (voucher's year first, else the latest enrollment)
        $studentIds  = $vouchers->pluck('student_id')->unique()->all();
        $enrollments = $studentIds
            ? Enrollment::with(['schoolClass:id,name', 'section:id,name'])->whereIn('student_id', $studentIds)->orderByDesc('id')->get()->groupBy('student_id')
            : collect();

        $placement = [];
        foreach ($vouchers as $voucher) {
            $list = $enrollments->get($voucher->student_id, collect());
            $e    = $list->firstWhere('academic_year_id', $voucher->academic_year_id) ?: $list->first();

            $placement[$voucher->id] = [
                'roll_no'       => $e ? $e->roll_no : '',
                'class_section' => $e ? trim(($e->schoolClass->name ?? '-') . ' - ' . ($e->section->name ?? '-')) : '-',
            ];
        }

        // Cards: whole filter, ignoring the Status dropdown (so the numbers always add up)
        $agg = $this->filteredQuery($filters, false)->toBase()
            ->selectRaw("COUNT(*) as total,
                SUM(fee_vouchers.status = 'unpaid') as unpaid_count,
                SUM(fee_vouchers.status = 'paid') as paid_count,
                SUM(fee_vouchers.status = 'cancelled') as cancelled_count,
                COALESCE(SUM(CASE WHEN fee_vouchers.status = 'unpaid' THEN IF(due_date < ?, amount_after_due, amount_before_due) ELSE 0 END), 0) as unpaid_amount,
                COALESCE(SUM(CASE WHEN fee_vouchers.status = 'paid' THEN amount_before_due ELSE 0 END), 0) as paid_amount", [today()->toDateString()])
            ->first();

        $cards = [
            'total'           => (int) $agg->total,
            'unpaid_count'    => (int) $agg->unpaid_count,
            'paid_count'      => (int) $agg->paid_count,
            'cancelled_count' => (int) $agg->cancelled_count,
            'unpaid_amount'   => round((float) $agg->unpaid_amount, 2),
            'paid_amount'     => round((float) $agg->paid_amount, 2),
        ];

        // Sparklines: per month trend (last 12 months), same filter but without the month / status filter
        $byMonth = $this->filteredQuery($filters, false, false)->toBase()
            ->selectRaw("period,
                COUNT(*) as total,
                SUM(fee_vouchers.status = 'cancelled') as cancelled_count,
                COALESCE(SUM(CASE WHEN fee_vouchers.status = 'unpaid' THEN IF(due_date < ?, amount_after_due, amount_before_due) ELSE 0 END), 0) as unpaid_amount,
                COALESCE(SUM(CASE WHEN fee_vouchers.status = 'paid' THEN amount_before_due ELSE 0 END), 0) as paid_amount", [today()->toDateString()])
            ->groupBy('period')
            ->orderByDesc('period')
            ->limit(12)
            ->get()
            ->reverse()
            ->values();

        $labels = $byMonth->map(fn($r) => Carbon::createFromFormat('Y-m-d', $r->period . '-01')->format('M Y'))->all();
        $cards['spark'] = [
            'total'     => ['labels' => $labels, 'data' => $byMonth->map(fn($r) => (int) $r->total)->all()],
            'unpaid'    => ['labels' => $labels, 'data' => $byMonth->map(fn($r) => round((float) $r->unpaid_amount, 2))->all()],
            'paid'      => ['labels' => $labels, 'data' => $byMonth->map(fn($r) => round((float) $r->paid_amount, 2))->all()],
            'cancelled' => ['labels' => $labels, 'data' => $byMonth->map(fn($r) => (int) $r->cancelled_count)->all()],
        ];

        // Printable = not cancelled, for the selected status
        $printable = match ($filters['status']) {
            'unpaid'    => $cards['unpaid_count'],
            'paid'      => $cards['paid_count'],
            'cancelled' => 0,
            default     => $cards['unpaid_count'] + $cards['paid_count'],
        };

        $schoolClasses = SchoolClass::where('status', 1)->orderBy('numeric_name')->get();
        $sections      = collect();
        if ($filters['class_id']) {
            $class    = SchoolClass::find($filters['class_id']);
            $sections = $class ? $class->mappedSections()->where('school_class_section.status', 1)->get() : collect();
        }

        $years  = AcademicYear::orderByDesc('start_date')->get();
        $year   = $filters['academic_year_id'] ? $years->firstWhere('id', $filters['academic_year_id']) : null;
        $months = $this->voucherMonthOptions($year);

        // Generate button: only the current session, with a class and a month picked
        $canGenerate = $filters['class_id'] && $filters['month'] && (int) $filters['academic_year_id'] === (int) $this->getActiveSessionId();

        // 1Bill No column only while 1Bill is enabled in Billing Settings
        $onebillEnabled = (bool) app(FeeVoucherService::class)->onebillSetting();

        return view('admin.fee_vouchers.index', compact(
            'vouchers', 'placement', 'cards', 'printable', 'filters', 'schoolClasses', 'sections', 'years', 'months', 'canGenerate', 'perPage', 'onebillEnabled'
        ) + ['printLimit' => self::PRINT_LIMIT]);
    }
    // End Method
    */

    // "Print these": every non-cancelled voucher of the current filter in one PDF (parts of PRINT_LIMIT when bigger)
    public function printList(FeeVoucherFilterRequest $request)
    {
        // q = the DataTables search box text of the page ("Print these" prints what the list shows)
        $filters = $this->listFilters($request, trim((string) $request->input('q', '')));
        $part    = $request->filled('part') ? (int) $request->part : 1;

        $ids = $this->filteredQuery($filters)
            ->where('fee_vouchers.status', '!=', 'cancelled')
            ->orderBy('period')
            ->orderBy('voucher_no')
            ->pluck('fee_vouchers.id')
            ->forPage($part, self::PRINT_LIMIT)
            ->all();

        abort_if(empty($ids), 404);

        $vouchers = FeeVoucher::whereIn('id', $ids)->orderBy('period')->orderBy('voucher_no')->get();

        return app(FeeVoucherService::class)->pdf($vouchers)->stream('fee-vouchers.pdf');
    }
    // End Method

    // "Print selected": ticked rows (POST, so 200 ids do not hit the URL length limit); cancelled ones are left out
    public function printSelected(Request $request)
    {
        $request->validate([
            'ids'   => ['required', 'array', 'max:' . self::PRINT_LIMIT],
            'ids.*' => ['integer', 'distinct'],
        ]);

        $vouchers = FeeVoucher::whereIn('id', $request->ids)
            ->where('status', '!=', 'cancelled')
            ->whereHas('student')
            ->orderBy('period')
            ->orderBy('voucher_no')
            ->get();

        abort_if($vouchers->isEmpty(), 404);

        return app(FeeVoucherService::class)->pdf($vouchers)->stream('fee-vouchers.pdf');
    }
    // End Method

    // One normalized filter array for page and print (year defaults to the current session, status to unpaid)
    // $search = DataTables search box text (data()); printList() passes its own q value, the page itself starts without search
    private function listFilters(FeeVoucherFilterRequest $request, string $search = ''): array
    {
        return [
            'academic_year_id' => $request->filled('academic_year_id') ? (int) $request->academic_year_id : $this->getActiveSessionId(),
            'month'            => $request->filled('month') ? $request->month : null,
            'class_id'         => $request->filled('class_id') ? (int) $request->class_id : null,
            'section_id'       => $request->filled('section_id') ? (int) $request->section_id : null,
            'status'           => $request->filled('status') ? $request->status : 'unpaid',
            // 'search'           => trim((string) $request->input('search', '')),
            'search'           => $search,
        ];
    }

    // Vouchers of the filter (no ordering, no select: callers add them). Vouchers of trashed students are left out.
    private function filteredQuery(array $f, bool $withStatus = true, bool $withMonth = true)
    {
        $currentYearId = $this->getActiveSessionId();
        $query         = FeeVoucher::query()->whereHas('student');

        if ($f['academic_year_id']) {
            $query->where('fee_vouchers.academic_year_id', $f['academic_year_id']);
        }
        if ($withMonth && $f['month']) {
            $query->where('fee_vouchers.period', $f['month']);
        }
        if ($withStatus && $f['status'] !== 'all') {
            $query->where('fee_vouchers.status', $f['status']);
        }

        // Class / section: same enrollment scope as Fee Defaulters (current year includes promotion gap classes)
        if ($f['class_id'] || $f['section_id']) {
            $yearId = $f['academic_year_id'];
            $query->whereIn('fee_vouchers.student_id', Enrollment::select('student_id')->where(function ($q) use ($f, $yearId, $currentYearId) {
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
            }));
        }

        // Search: voucher no (digits), student name, admission no
        if ($f['search'] !== '') {
            $term = $f['search'];
            $like = '%' . addcslashes($term, '%_\\') . '%';

            $query->where(function ($w) use ($term, $like) {
                if (ctype_digit($term)) {
                    $w->orWhere('fee_vouchers.voucher_no', (int) $term);
                    $w->orWhere('fee_vouchers.consumer_no', $term); // 1Bill No (exact, indexed)
                }
                $w->orWhereHas('student', function ($s) use ($like) {
                    $s->where(function ($x) use ($like) {
                        $x->where('first_name', 'like', $like)
                            ->orWhere('last_name', 'like', $like)
                            ->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", [$like])
                            ->orWhere('admission_no', 'like', $like);
                    });
                });
            });
        }

        return $query;
    }

    // Month dropdown: months of the selected year up to NEXT month (vouchers can be made one month ahead), newest first
    private function voucherMonthOptions(?AcademicYear $year): array
    {
        $end   = today()->startOfMonth()->addMonth();
        $start = today()->startOfMonth()->subMonths(11);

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
    // End Method
}
