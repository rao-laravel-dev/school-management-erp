<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\BankAccount;
use App\Models\BillingSetting;
use App\Models\FeeVoucher;
use App\Models\SiteSetting;
use App\Models\Student;
use App\Models\StudentFeeFine;
use App\Models\StudentFees;
use App\Models\Transaction;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

// Late fee + arrears: Collect Fees, mobile API and the fee voucher all use these methods
class FeeVoucherService
{
    private ?array $setting = null;

    /**
     * Current academic year's late fee amount and cutoff month (fees_from_month).
     * Missing row, amount 0 or no fees_from_month = no late fee at all.
     */
    public function lateFeeSetting(): array
    {
        if ($this->setting === null) {
            $yearId = AcademicYear::where('is_current', 1)->value('id');
            $row    = $yearId ? BillingSetting::where('academic_year_id', $yearId)->first() : null;

            $this->setting = [
                'amount'     => $row ? (float) $row->late_fee_amount : 0.0,
                'from_month' => $row ? $row->fees_from_month : null,
            ];
        }

        return $this->setting;
    }

    // Month (Y-m) a fee row belongs to: period, else the due date's month
    public function monthOf(StudentFees $fee): string
    {
        return $fee->period ?: Carbon::parse($fee->due_date)->format('Y-m');
    }

    /**
     * Pending late fees (runtime, nothing is stored until paid), one query for all students.
     * Returns [student_id => [month => {month, due_date, amount, student_fee_id}]]
     */
    public function pendingLateFees(int|array $studentIds): Collection
    {
        $ids = (array) $studentIds;
        $s   = $this->lateFeeSetting();

        if (!$ids || $s['amount'] <= 0 || !$s['from_month']) {
            return collect();
        }

        $rows = StudentFees::with('fines')
            ->whereIn('student_id', $ids)
            ->where('status', '!=', 'excluded')
            ->orderBy('id')
            ->get();

        $result = collect();
        foreach ($rows->groupBy('student_id') as $studentId => $studentRows) {
            $fined   = $studentRows->filter(fn($f) => $f->fines->isNotEmpty())->pluck('id')->all();
            $pending = $this->computePending($studentRows, $fined);

            if ($pending->isNotEmpty()) {
                $result[$studentId] = $pending;
            }
        }

        return $result;
    }

    /**
     * Arrears for month $month: unpaid balance of earlier months' rows + their pending late fees.
     * A row is either current or earlier, never both, so nothing is counted twice.
     */
    public function arrears(int $studentId, string $month): array
    {
        $balance = StudentFees::where('student_id', $studentId)
            ->whereIn('status', ['unpaid', 'partial'])
            ->get()
            ->filter(fn($f) => $this->monthOf($f) < $month)
            ->sum(fn($f) => (float) $f->amount - (float) $f->discount - (float) $f->paid_amount);

        $lateFee = $this->pendingLateFees($studentId)
            ->get($studentId, collect())
            ->filter(fn($late, $m) => $m < $month)
            ->sum('amount');

        return [
            'balance'  => round($balance, 2),
            'late_fee' => round($lateFee, 2),
            'total'    => round($balance + $lateFee, 2),
        ];
    }

    /**
     * Overdue dues of a student as of today (one rule for the Collect Fees "Previous Dues" badge and the Student Ledger Defaulter badge):
     * unpaid / partial rows with due_date before today (pending amount) + their pending late fees.
     * Returns balance, late_fee, total, months (distinct overdue months incl. late fee months).
     */
    public function overdue(int $studentId): array
    {
        $rows = StudentFees::where('student_id', $studentId)
            ->whereIn('status', ['unpaid', 'partial'])
            ->whereDate('due_date', '<', today())
            ->get()
            ->filter(fn($f) => ((float) $f->amount - (float) $f->discount - (float) $f->paid_amount) > 0);

        $late = $this->pendingLateFees($studentId)->get($studentId, collect());

        $balance = $rows->sum(fn($f) => (float) $f->amount - (float) $f->discount - (float) $f->paid_amount);
        $lateFee = $late->sum('amount');

        return [
            'balance'  => round($balance, 2),
            'late_fee' => round($lateFee, 2),
            'total'    => round($balance + $lateFee, 2),
            'months'   => $rows->map(fn($f) => $this->monthOf($f))->merge($late->keys())->unique()->count(),
        ];
    }

    /**
     * Set-based version of overdue() for many students (Fee Defaulters report, T352): same rule, same numbers, no per-student loop.
     * Returns [student_id => ['balance','late_fee','total','months','month_list']], students with total 0 are left out.
     * $month (Y-m): only that month's overdue rows and that month's pending late fee; null = everything overdue till today.
     */
    public function overdueMany(array $studentIds, ?string $month = null): Collection
    {
        $result = collect();
        $ids    = array_values(array_unique(array_map('intval', $studentIds)));

        if (!$ids) {
            return $result;
        }

        // Same rows as overdue(): unpaid / partial, due_date before today, pending > 0
        $rows = collect();
        foreach (array_chunk($ids, 1000) as $chunk) {
            $rows = $rows->concat(
                StudentFees::select('id', 'student_id', 'period', 'due_date', 'amount', 'discount', 'paid_amount')
                    ->whereIn('student_id', $chunk)
                    ->whereIn('status', ['unpaid', 'partial'])
                    ->whereDate('due_date', '<', today())
                    ->get()
                    ->filter(fn($f) => ((float) $f->amount - (float) $f->discount - (float) $f->paid_amount) > 0)
            );
        }

        if ($month) {
            $rows = $rows->filter(fn($f) => $this->monthOf($f) === $month);
        }

        $rowsByStudent = $rows->groupBy('student_id');
        $lateByStudent = $this->pendingLateFees($ids); // one set-based call for all students

        foreach (array_unique(array_merge($rowsByStudent->keys()->all(), $lateByStudent->keys()->all())) as $studentId) {
            $studentRows = $rowsByStudent->get($studentId, collect());
            $late        = $lateByStudent->get($studentId, collect());

            if ($month) {
                $late = $late->filter(fn($l, $m) => $m === $month);
            }

            $balance = $studentRows->sum(fn($f) => (float) $f->amount - (float) $f->discount - (float) $f->paid_amount);
            $lateFee = $late->sum('amount');
            $months  = $studentRows->map(fn($f) => $this->monthOf($f))->merge($late->keys())->unique()->sort()->values();

            if (round($balance + $lateFee, 2) <= 0) {
                continue;
            }

            $result[$studentId] = [
                'balance'    => round($balance, 2),
                'late_fee'   => round($lateFee, 2),
                'total'      => round($balance + $lateFee, 2),
                'months'     => $months->count(),
                'month_list' => $months->all(),
            ];
        }

        return $result;
    }

    /**
     * Charge the pending late fee of the given months. Call inside the caller's DB::transaction().
     * Locks the student's fee rows so a double click cannot charge the same month twice.
     * Each late fee = one Transaction (category fee, fine = amount, note "Late fee") + one student_fee_fines row.
     * $groupId is shared with the caller's fee transactions so the receipt groups them.
     * Returns the total late fee charged.
     */
    public function collectLateFees(int $studentId, array $months, array $payment, ?int &$groupId = null): float
    {
        $rows = StudentFees::where('student_id', $studentId)
            ->where('status', '!=', 'excluded')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $fined = StudentFeeFine::whereIn('student_fee_id', $rows->pluck('id'))
            ->lockForUpdate()
            ->pluck('student_fee_id')
            ->all();

        $pending = $this->computePending($rows, $fined);

        $isCash        = ($payment['payment_method'] ?? 'cash') === 'cash';
        $bankAccountId = $isCash
            ? BankAccount::where('bank_type', 'cash')->value('id')
            : ($payment['bank_account_id'] ?? null);

        $total = 0.0;

        foreach (array_unique($months) as $month) {
            $late = $pending->get($month);
            if (!$late) {
                continue;
            }

            $transaction = Transaction::create([
                'payment_group_id' => $groupId,
                'bank_account_id'  => $bankAccountId,
                'user_id'          => auth()->id(),
                'student_fee_id'   => $late->student_fee_id,
                'type'             => 'income',
                'category'         => 'fee',
                'amount'           => $late->amount,
                'fine'             => $late->amount,
                'payment_method'   => $payment['payment_method'] ?? 'cash',
                'reference_no'     => $payment['reference_no'] ?? null,
                'transaction_date' => now(),
                'note'             => 'Late fee',
            ]);

            if ($groupId === null) {
                $groupId = $transaction->id;
                $transaction->payment_group_id = $groupId;
                $transaction->save();
            }

            StudentFeeFine::create([
                'student_fee_id'  => $late->student_fee_id,
                'calculated_fine' => $late->amount,
                'applied_fine'    => $late->amount,
                'reason'          => 'Late fee',
                'applied_by'      => auth()->id(),
                'transaction_id'  => $transaction->id,
            ]);

            if ($bankAccountId) {
                BankAccount::where('id', $bankAccountId)->increment('current_balance', $late->amount);
            }

            $total += $late->amount;
        }

        return $total;
    }

    /**
     * Move the due date of the student's unpaid/partial rows of $month to $date (only rows with an earlier due date).
     * The late fee of that month disappears automatically (it is runtime). Returns the number of rows updated.
     */
    public function extendDueDate(int $studentId, string $month, string $date): int
    {
        return DB::transaction(function () use ($studentId, $month, $date) {
            $rows = StudentFees::where('student_id', $studentId)
                ->whereIn('status', ['unpaid', 'partial'])
                ->lockForUpdate()
                ->get()
                ->filter(fn($f) => $this->monthOf($f) === $month && $f->due_date->toDateString() < $date);

            foreach ($rows as $row) {
                // Old rows have no period (month came from due_date): pin the original month before moving the date
                if (!$row->period) {
                    $row->period = $month;
                }
                $row->due_date = $date;
                $row->save();
            }

            // Unpaid voucher of this student shows the new due date and no late fee
            $this->refreshUnpaid($studentId);

            return $rows->count();
        });
    }

    /**
     * Create or update the voucher of one student for month $month (Y-m).
     * A student has one voucher per month: an existing unpaid / cancelled row is updated in place
     * (voucher_no never changes), a paid one is refused. Refusals are ValidationExceptions (422 for AJAX).
     */
    public function generate(Student $student, string $month): FeeVoucher
    {
        return DB::transaction(function () use ($student, $month) {
            // Lock the student's fee rows so a double click cannot build two vouchers
            StudentFees::where('student_id', $student->id)->orderBy('id')->lockForUpdate()->get();

            $voucher = FeeVoucher::where('student_id', $student->id)->where('period', $month)->lockForUpdate()->first();

            if ($voucher && $voucher->status === 'paid') {
                throw ValidationException::withMessages(['month' => 'The voucher of this month is already paid.']);
            }

            $calc = $this->calculate($student->id, $month);

            if ($calc['payable'] <= 0) {
                // old: 'Nothing is payable for this month.'
                throw ValidationException::withMessages(['month' => $this->nothingPayableReason($student->id, $month)]);
            }

            $data = collect($calc)->except('payable')->all() + [
                'academic_year_id' => AcademicYear::where('is_current', 1)->value('id'),
                'bank_account_id'  => $this->billingRow()?->voucher_bank_account_id,
            ];

            // 1Bill enabled: the voucher carries its 1Bill number (consumer_no); disabled = column untouched
            $onebill = $this->onebillSetting();

            if ($voucher) {
                // Regenerate / reactivate: same row, same voucher_no
                $voucher->update($data + ['issue_date' => today(), 'status' => 'unpaid', 'paid_at' => null, 'regenerated_by' => auth()->id(), 'regenerated_at' => now()]
                    + ($onebill ? ['consumer_no' => $this->onebillNumber($onebill, $voucher->voucher_no)] : []));

                return $voucher;
            }

            $voucherNo = (int) FeeVoucher::lockForUpdate()->max('voucher_no') + 1;

            return FeeVoucher::create($data + [
                // 'voucher_no' => (int) FeeVoucher::lockForUpdate()->max('voucher_no') + 1,
                'voucher_no' => $voucherNo,
                'student_id' => $student->id,
                'period'     => $month,
                'issue_date' => today(),
                'status'     => 'unpaid',
                'created_by' => auth()->id(),
            ] + ($onebill ? ['consumer_no' => $this->onebillNumber($onebill, $voucherNo)] : []));
        });
    }

    /**
     * Why a voucher of month $month has nothing to pay (used by generate() / Reactivate): excluded row, no row at all, or all paid.
     */
    public function nothingPayableReason(int $studentId, string $month): string
    {
        $label = Carbon::createFromFormat('Y-m-d', $month . '-01')->format('F Y');
        $rows  = StudentFees::with('feeType')->where('student_id', $studentId)->get()
            ->filter(fn($f) => $this->monthOf($f) === $month);

        if ($rows->isEmpty()) {
            return "No fee generated for {$label}.";
        }

        $excluded = $rows->firstWhere('status', 'excluded');
        if ($excluded && $rows->whereIn('status', ['unpaid', 'partial'])->isEmpty() && $rows->where('status', 'paid')->isEmpty()) {
            $name = $excluded->feeType->name ?? 'Fee';
            return "{$label}: {$name} row is Excluded (N/A). Restore it first.";
        }

        return "All fees of {$label} are already paid.";
    }

    /**
     * After new fee rows were created (Generate Now, Approve, Assign Fee): a voucher that does not list one of the student's
     * open (unpaid / partial) rows of its month is stale. Unpaid = refreshed from the current rows (refreshUnpaid), cancelled =
     * reactivated with a fresh calculate() (generate(): same voucher_no). A voucher that already lists every open row (e.g. cancelled by
     * the admin) and paid vouchers are never touched; a student with no voucher is not handled here (the caller creates it).
     * $month = only that voucher period, null = every period. Returns ['refreshed' => n, 'reactivated' => n].
     */
    public function syncWithNewRows(int|array $studentIds, ?string $month = null): array
    {
        $ids = array_values(array_unique((array) $studentIds));
        $out = ['refreshed' => 0, 'reactivated' => 0];

        if (!$ids) {
            return $out;
        }

        // [student_id => [month => [open row ids]]]
        $openIds = StudentFees::whereIn('student_id', $ids)
            ->whereIn('status', ['unpaid', 'partial'])
            ->get()
            ->groupBy('student_id')
            ->map(fn($rows) => $rows->groupBy(fn($f) => $this->monthOf($f))->map(fn($g) => $g->pluck('id')->all()));

        $vouchers = FeeVoucher::whereIn('student_id', $ids)
            ->whereIn('status', ['unpaid', 'cancelled'])
            ->when($month, fn($q) => $q->where('period', $month))
            ->get();

        $refresh = [];
        $revive  = [];

        foreach ($vouchers as $voucher) {
            $open = $openIds->get($voucher->student_id, collect())->get($voucher->period, []);

            if (!array_diff($open, $voucher->student_fee_ids ?: [])) {
                continue; // nothing new for this voucher (or no open row in its month)
            }

            if ($voucher->status === 'unpaid') {
                $refresh[$voucher->student_id] = true;
                $out['refreshed']++;
            } else {
                $revive[] = [$voucher->student_id, $voucher->period];
            }
        }

        if ($refresh) {
            DB::transaction(fn() => $this->refreshUnpaid(array_keys($refresh)));
        }

        foreach ($revive as [$studentId, $period]) {
            $student = Student::find($studentId);

            try {
                if ($student) {
                    $this->generate($student, $period);
                    $out['reactivated']++;
                }
            } catch (ValidationException $e) {
                // nothing payable: the voucher stays cancelled
            }
        }

        return $out;
    }

    /**
     * Recalculate every UNPAID voucher of the given students (amounts, arrears, late fee, due date, rows).
     * voucher_no and issue_date never change; paid / cancelled vouchers are never touched.
     * Call inside the caller's DB::transaction() after a payment, exclude, reassign or due date change.
     */
    public function refreshUnpaid(int|array $studentIds): void
    {
        $ids = (array) $studentIds;

        // Status first: a voucher whose rows are all settled becomes paid / cancelled and is not recalculated
        $this->syncStatus($ids);

        $vouchers = FeeVoucher::whereIn('student_id', $ids)->where('status', 'unpaid')->lockForUpdate()->get();

        foreach ($vouchers as $voucher) {
            $calc = $this->calculate($voucher->student_id, $voucher->period);

            if ($calc['payable'] <= 0) {
                continue;
            }

            // Rows stay listed once they were on the voucher, so paid vs cancelled can still be decided later
            $merged = array_values(array_unique(array_merge($voucher->student_fee_ids ?: [], $calc['student_fee_ids'])));

            // Ungenerate: rows deleted since are dropped from the list (existing ids only, order kept)
            $existing                = StudentFees::whereIn('id', $merged)->pluck('id')->all();
            $calc['student_fee_ids'] = array_values(array_intersect($merged, $existing));

            $voucher->update(collect($calc)->except('payable')->all());
        }
    }

    /**
     * Unpaid vouchers: all rows settled and at least one paid = paid (+ paid_at); all rows excluded = cancelled;
     * anything still open (also a newer row of an earlier or the same month) keeps the voucher unpaid.
     * A partial payment keeps it unpaid (refreshUnpaid shrinks its amounts).
     */
    public function syncStatus(int|array $studentIds): void
    {
        $ids      = (array) $studentIds;
        $vouchers = FeeVoucher::whereIn('student_id', $ids)->where('status', 'unpaid')->lockForUpdate()->get();

        if ($vouchers->isEmpty()) {
            return;
        }

        $open = StudentFees::whereIn('student_id', $ids)
            ->whereIn('status', ['unpaid', 'partial'])
            ->get()
            ->groupBy('student_id');

        $listed = StudentFees::whereIn('id', $vouchers->pluck('student_fee_ids')->flatten()->filter()->unique())->get()->keyBy('id');

        foreach ($vouchers as $voucher) {
            $stillOpen = $open->get($voucher->student_id, collect())
                ->contains(fn($f) => $this->monthOf($f) <= $voucher->period);

            if ($stillOpen) {
                continue;
            }

            $listedIds = collect($voucher->student_fee_ids ?: []);
            $rows      = $listedIds->map(fn($id) => $listed->get($id))->filter();

            // Ungenerate: listed rows that no longer exist are dropped from the voucher;
            // every listed row deleted (nothing open, nothing paid) = cancelled, never a stale unpaid amount
            if ($listedIds->isNotEmpty() && $rows->count() < $listedIds->count()) {
                $voucher->update(['student_fee_ids' => $rows->pluck('id')->values()->all()]);
            }

            if ($rows->isEmpty()) {
                if ($listedIds->isNotEmpty()) {
                    $voucher->update(['status' => 'cancelled']);
                }
                continue;
            }

            // A listed row is still open (e.g. its month moved): the voucher stays unpaid
            if ($rows->contains(fn($f) => in_array($f->status, ['unpaid', 'partial']))) {
                continue;
            }

            if ($rows->contains(fn($f) => $f->status === 'paid')) {
                $voucher->update(['status' => 'paid', 'paid_at' => now()]);
            } else {
                $voucher->update(['status' => 'cancelled']);
            }
        }
    }

    /**
     * Data for the voucher PDF view, one entry per voucher (loads everything in a few queries).
     * Unpaid vouchers list only their open rows, so the head lines add up to the printed amounts.
     */
    public function pdfData(Collection $vouchers): array
    {
        $vouchers = new EloquentCollection($vouchers->all()); // callers may pass collect([$voucher]); load() needs this type
        $vouchers->load(['student.parent', 'student.enrollments.schoolClass', 'student.enrollments.section', 'bankAccount', 'createdBy', 'regeneratedBy']);

        $rows = StudentFees::with(['feeType', 'feeAssignment'])
            ->whereIn('id', $vouchers->pluck('student_fee_ids')->flatten()->filter()->unique())
            ->get()
            ->keyBy('id');

        $settings = BillingSetting::whereIn('academic_year_id', $vouchers->pluck('academic_year_id')->unique())
            ->get()
            ->keyBy('academic_year_id');

        // Late fee inside the arrears of each unpaid voucher: one query for all students
        $pendingLate = $this->pendingLateFees($vouchers->where('status', 'unpaid')->pluck('student_id')->unique()->all());

        $school = SiteSetting::current();
        $logo   = $this->logoDataUri($school);

        // T369: queries line (Site Settings phone / email) + bank logo strip once per billing setting (not per voucher)
        $queries        = $this->queriesLine($school);
        $logosBySetting = [];

        $items = [];
        foreach ($vouchers as $voucher) {
            $student    = $voucher->student;
            $enrollment = $student->enrollments->firstWhere('academic_year_id', $voucher->academic_year_id)
                ?: $student->enrollments->sortByDesc('id')->first();

            $heads = collect($voucher->student_fee_ids ?: [])
                ->map(fn($id) => $rows->get($id))
                ->filter(fn($f) => $f
                    && $this->monthOf($f) === $voucher->period
                    && ($voucher->status !== 'unpaid' || in_array($f->status, ['unpaid', 'partial'])))
                ->values();

            $arrearsLate = $voucher->status === 'unpaid'
                ? $pendingLate->get($voucher->student_id, collect())->filter(fn($late, $m) => $m < $voucher->period)->sum('amount')
                : 0;

            $setting = $settings->get($voucher->academic_year_id);

            $logoKey = $setting ? $setting->id : 0;
            if (!isset($logosBySetting[$logoKey])) {
                $logosBySetting[$logoKey] = $this->voucherLogos($setting);
            }
            $validityDays = $setting ? (int) $setting->voucher_validity_days : 0;

            $items[] = [
                'voucher'      => $voucher,
                'student'      => $student,
                'className'    => $enrollment?->schoolClass?->name ?: '-',
                'sectionName'  => $enrollment?->section?->name ?: '-',
                'father'       => $student->parent->father_name ?? '-',
                'monthLabel'   => Carbon::createFromFormat('Y-m-d', $voucher->period . '-01')->format('F Y'),
                'heads'        => $heads,
                'headDiscount' => (float) $heads->sum('discount'),
                'headPaid'     => (float) $heads->sum('paid_amount'),
                'arrearsLate'  => (float) $arrearsLate,
                'note'         => $setting?->voucher_note,
                'lateFeeAmount' => $setting ? (float) $setting->late_fee_amount : 0.0,
                'onebill'      => $setting && $setting->onebill_enabled ? $setting : null,
                'words'        => $this->amountInWords((float) $voucher->amount_before_due),
                'wordsAfter'   => $this->amountInWords((float) $voucher->amount_after_due),
                // T369: voucher PDF redesign
                'logos'          => $logosBySetting[$logoKey],
                'paymentMethods' => $setting ? $setting->voucher_payment_methods : null,
                'validityDate'   => $validityDays > 0 ? $voucher->due_date->copy()->addDays($validityDays) : null,
                'overdue'        => $voucher->status === 'unpaid' && $voucher->due_date->lt(today()),
                'numbers'        => $this->voucherNumbers($voucher),
                'consumerLabel'  => $setting && $setting->onebill_enabled && $setting->voucher_consumer_enabled && $setting->voucher_consumer_label ? $setting->voucher_consumer_label : null,
                'lineCount'      => $heads->count() + ($heads->sum('discount') > 0 ? 1 : 0) + ($heads->sum('paid_amount') > 0 ? 1 : 0) + ($voucher->arrears > 0 ? 1 : 0),
            ];
        }

        // return ['items' => $items, 'school' => $school, 'logo' => $logo];
        return ['items' => $items, 'school' => $school, 'logo' => $logo, 'queries' => $queries];
    }

    /**
     * Numbers printed on the voucher (1Bill Invoice No + optional second consumer line).
     * Today both come from consumer_no (voucher based, built in onebillNumber()); when the bank's real invoice number is stored
     * in onebill_invoice_no (API / new format) it is printed as the invoice no and consumer_no stays the consumer no.
     */
    public function voucherNumbers(FeeVoucher $voucher): array
    {
        return [
            'invoice'  => $voucher->onebill_invoice_no ?: $voucher->consumer_no,
            'consumer' => $voucher->consumer_no,
        ];
    }

    // "For queries ... contact the Fee Office at <phone> or <email>" from Site Settings; null when neither is set
    private function queriesLine(SiteSetting $school): ?string
    {
        $phone = trim((string) $school->phone);
        $email = trim((string) $school->email);

        if ($phone === '' && $email === '') {
            return null;
        }

        $line = 'For queries regarding the fee voucher, contact the Fee Office';
        if ($phone !== '') {
            $line .= ' at ' . $phone;
        }
        if ($email !== '') {
            $line .= ($phone !== '' ? ' or email ' : ' at ') . $email;
        }

        return $line . '.';
    }

    private array $logoCache = [];

    /**
     * Bank / wallet logos of a billing setting for the Student Fee Slip: ONE row, every logo fits its cell
     * (strip width / count, max height 8 mm), aspect ratio kept. Small PNG data URIs (dompdf decodes each once, webp is not
     * re-converted per voucher); missing files are skipped.
     */
    private function voucherLogos(?BillingSetting $setting): array
    {
        $paths = [];
        $files = $setting ? (array) $setting->voucher_logos : [];
        foreach ($files as $file) {
            $path = ImageService::path($file, 'billing');
            if ($path) {
                $paths[] = $path;
            }
        }

        if (!$paths) {
            return [];
        }

        // old: $maxW = (int) floor(700 / count($paths)) - 8; $maxH = 30; (about 8 mm)
        $maxW = (int) floor(700 / count($paths)) - 4;   // strip is about 700 px wide inside the copy box, minimal cell padding
        // old: $maxH = (int) min(45, floor($maxW / 2.5)); (12 mm); +10% = 50 px
        $maxH = (int) min(50, floor($maxW / 2.5));      // 12 mm (45 px) at most; 10 logos still fit one row because height follows the cell width
        $out  = [];

        foreach ($paths as $path) {
            if (!isset($this->logoCache[$path])) {
                $size = @getimagesize($path);
                if (!$size || $size[0] < 1 || $size[1] < 1) {
                    continue;
                }
                $this->logoCache[$path] = [
                    'src' => (new ImageManager(new Driver()))->read($path)->scaleDown(height: 120)->toPng()->toDataUri(),
                    'w'   => $size[0],
                    'h'   => $size[1],
                ];
            }

            $c     = $this->logoCache[$path];
            $scale = min($maxW / $c['w'], $maxH / $c['h']);
            // 's' = smaller sizes (75% / 50% of the height) used by the tighter density steps of a crowded voucher
            $sizes = [];
            foreach ([1, 0.75, 0.5] as $f) {
                $sc      = min($maxW / $c['w'], ($maxH * $f) / $c['h']);
                $sizes[] = ['w' => max(1, (int) floor($c['w'] * $sc)), 'h' => max(1, (int) floor($c['h'] * $sc))];
            }
            $out[] = ['src' => $c['src'], 'w' => max(1, (int) floor($c['w'] * $scale)), 'h' => max(1, (int) floor($c['h'] * $scale)), 's' => $sizes];
        }

        return $out;
    }

    // Site Settings logo as a small PNG data URI for dompdf (webp converted with GD, max 300px wide); null when not set / missing
    public function logoDataUri(SiteSetting $school): ?string
    {
        $path = $school->logo ? public_path('uploads/site_setting/' . $school->logo) : null;

        if (!$path || !is_file($path)) {
            return null;
        }

        return (new ImageManager(new Driver()))->read($path)->scaleDown(width: 300)->toPng()->toDataUri();
    }

    // Voucher PDF (A4 portrait, student slip on top, compact copies below, font subsetting keeps the file small); callers stream or download it
    public function pdf(Collection $vouchers)
    {
        return Pdf::loadView('admin.fee_voucher.voucher_pdf', $this->pdfData($vouchers))->setPaper('a4', 'portrait')->setOption(['enable_font_subsetting' => true]);
    }

    /**
     * Fee rows and receipts of one student for the portal Fee Ledger.
     * Returns ['fees' => rows, 'payments' => one entry per receipt (group id, or the transaction id)].
     */
    public function ledger(int $studentId): array
    {
        $fees = StudentFees::with(['feeType', 'feeAssignment'])
            ->withSum('transactions as concession_sum', 'discount') // Paid column = cash, concession shown apart
            ->where('student_id', $studentId)
            ->where('status', '!=', 'excluded')
            ->orderByDesc('due_date')
            ->orderByDesc('id')
            ->get();

        $payments = Transaction::with(['studentFee.feeType', 'studentFee.feeAssignment'])
            ->whereIn('student_fee_id', $fees->pluck('id'))
            ->where('category', 'fee')
            ->orderByDesc('id')
            ->get()
            ->groupBy(fn($t) => $t->payment_group_id ?: $t->id)
            ->map(fn($group, $receiptId) => (object) [
                'receipt_id' => $receiptId,
                'date'       => $group->first()->transaction_date,
                'amount'     => $group->sum('amount'),
                'method'     => $group->first()->payment_method,
                'heads'      => $group->map(fn($t) => $t->fine > 0
                    ? 'Late fee'
                    : (($t->studentFee->feeType->name ?? '-') . ($t->studentFee->feeAssignment ? ' - ' . $t->studentFee->feeAssignment->title : '')))
                    ->unique()
                    ->implode(', '),
            ])
            ->values();

        return ['fees' => $fees, 'payments' => $payments];
    }

    /**
     * Fee statement of one student (admin Student Ledger, T347): charges + payments + late fee in date order with a running balance.
     * ledger() above is NOT used or changed (portals keep it).
     * - Charge row per fee row (due date); amount - discount is the debit. Excluded rows are kept (excluded = true) but never counted.
     * - Payment row per receipt (payment_group_id, or the transaction id). A paid late fee is its own transaction (amount = fine),
     *   so a group with fine shows a "Late fee" debit row first and the receipt total as the credit.
     * - Pending late fee (runtime, pendingLateFees = same as Collect Fees) is a debit row and IS counted in the balance.
     * - $academicYearId: rows before the year start become one opening balance, rows after the year end are dropped.
     * Returns ['opening' => float|null (null = no year selected), 'rows' => Collection, 'totals' => [amount, discount, paid, closing], 'year' => ?AcademicYear]
     */
    public function statement(int $studentId, ?int $academicYearId = null): array
    {
        $fees = StudentFees::with(['feeType', 'feeAssignment'])
            ->where('student_id', $studentId)
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();

        $feeTitle = fn($f) => ($f->feeType->name ?? '-') . ($f->feeAssignment ? ' - ' . $f->feeAssignment->title : '');
        $seq      = 0;
        $rows     = collect();

        foreach ($fees as $f) {
            $month  = $this->monthOf($f);
            // Row date = day the fee was generated / assigned (created_at); if that is later than the due date, the due date is kept
            $due      = $f->due_date->toDateString();
            $created  = $f->created_at ? $f->created_at->toDateString() : $due;
            $rows[] = (object) [
                'type'        => 'charge',
                'date'        => min($created, $due),
                'due_date'    => $due,
                'order'       => 0,
                'seq'         => $seq++,
                'description' => $feeTitle($f) . ' (' . Carbon::parse($month . '-01')->format('M Y') . ')',
                'amount'      => (float) $f->amount,
                'discount'    => (float) $f->discount,
                'debit'       => (float) $f->amount - (float) $f->discount,
                'paid'        => 0.0,
                'excluded'    => $f->status === 'excluded',
                'status'      => $f->status,
                'receipt_id'  => null,
                'method'      => null,
            ];
        }

        $feesById = $fees->where('status', '!=', 'excluded')->keyBy('id');

        $payments = Transaction::whereIn('student_fee_id', $feesById->keys())
            ->where('category', 'fee')
            ->orderBy('id')
            ->get()
            ->groupBy(fn($t) => $t->payment_group_id ?: $t->id);

        foreach ($payments as $receiptId => $group) {
            $date  = $group->first()->transaction_date->toDateString();
            $late  = (float) $group->sum('fine');
            $total = (float) $group->sum('amount');

            if ($late > 0) {
                // Month of the paid late fee = month of the fee row it was charged against (same as the pending row)
                $lateMonths = $group->filter(fn($t) => (float) $t->fine > 0)
                    ->map(fn($t) => $feesById->get($t->student_fee_id))
                    ->filter()
                    ->map(fn($f) => Carbon::parse($this->monthOf($f) . '-01')->format('M Y'))
                    ->unique()
                    ->values();

                $rows[] = (object) [
                    'type'        => 'late_paid',
                    'date'        => $date,
                    'due_date'    => null,
                    'order'       => 0,
                    'seq'         => $seq++,
                    'description' => $lateMonths->isNotEmpty() ? 'Late fee (' . $lateMonths->implode(', ') . ')' : 'Late fee',
                    'amount'      => $late,
                    'discount'    => 0.0,
                    'debit'       => $late,
                    'paid'        => 0.0,
                    'excluded'    => false,
                    'status'      => 'paid',
                    'receipt_id'  => null,
                    'method'      => null,
                ];
            }

            $rows[] = (object) [
                'type'        => 'payment',
                'date'        => $date,
                'due_date'    => null,
                'order'       => 1,
                'seq'         => $seq++,
                'description' => 'Payment: ' . $group->map(fn($t) => $t->fine > 0
                    ? 'Late fee'
                    : (isset($feesById[$t->student_fee_id]) ? $feeTitle($feesById[$t->student_fee_id]) : '-'))
                    ->unique()->implode(', '),
                'amount'      => 0.0,
                'discount'    => 0.0,
                'debit'       => 0.0,
                'paid'        => $total,
                'excluded'    => false,
                'status'      => null,
                'receipt_id'  => $receiptId,
                'method'      => $group->first()->payment_method,
            ];

            // Concession given at collection (transactions.discount): its own line, debit = amount - discount like a fee row,
            // so running balance and footer (amount - discount - paid = closing) stay consistent; Paid stays cash only
            $concession = (float) $group->sum('discount');
            if ($concession > 0) {
                $rows[] = (object) [
                    'type'        => 'concession',
                    'date'        => $date,
                    'due_date'    => null,
                    'order'       => 1,
                    'seq'         => $seq++,
                    'description' => 'Concession at collection',
                    'amount'      => 0.0,
                    'discount'    => $concession,
                    'debit'       => -$concession,
                    'paid'        => 0.0,
                    'excluded'    => false,
                    'status'      => null,
                    'receipt_id'  => $receiptId,
                    'method'      => null,
                ];
            }
        }

        // Pending late fee: same source as the Collect Fees page
        foreach ($this->pendingLateFees($studentId)->get($studentId, collect()) as $late) {
            $rows[] = (object) [
                'type'        => 'pending_late',
                'date'        => $late->due_date,
                'due_date'    => $late->due_date,
                'order'       => 0,
                'seq'         => $seq++,
                'description' => 'Late fee (' . Carbon::parse($late->month . '-01')->format('M Y') . ')',
                'amount'      => (float) $late->amount,
                'discount'    => 0.0,
                'debit'       => (float) $late->amount,
                'paid'        => 0.0,
                'excluded'    => false,
                'status'      => 'pending',
                'receipt_id'  => null,
                'method'      => null,
            ];
        }

        $rows = $rows->sortBy([['date', 'asc'], ['order', 'asc'], ['seq', 'asc']])->values();

        // Year filter: earlier rows -> one opening balance, later rows dropped (no year or no dates = no filter)
        $year    = $academicYearId ? AcademicYear::find($academicYearId) : null;
        $opening = null;

        if ($year && $year->start_date) {
            $start   = $year->start_date->toDateString();
            $opening = round($rows->filter(fn($r) => !$r->excluded && $r->date < $start)->sum(fn($r) => $r->debit - $r->paid), 2);
            $rows    = $rows->filter(fn($r) => $r->date >= $start)->values();
        }
        if ($year && $year->end_date) {
            $end  = $year->end_date->toDateString();
            $rows = $rows->filter(fn($r) => $r->date <= $end)->values();
        }

        // Running balance (excluded rows have none and are not counted)
        $running = (float) $opening;
        foreach ($rows as $r) {
            if ($r->excluded) {
                $r->balance = null;
                continue;
            }
            $running   += $r->debit - $r->paid;
            $r->balance = round($running, 2);
        }

        $counted = $rows->where('excluded', false);

        return [
            'opening' => $opening,
            'rows'    => $rows,
            'totals'  => [
                'amount'   => round($counted->sum('amount'), 2),
                'discount' => round($counted->sum('discount'), 2),
                'paid'     => round($counted->sum('paid'), 2),
                'late'         => round($counted->whereIn('type', ['late_paid', 'pending_late'])->sum('amount'), 2), // summary card: paid + pending late fee
                'late_pending' => round($counted->where('type', 'pending_late')->sum('amount'), 2),
                'closing'  => round($running, 2),
            ],
            'year'    => $year,
        ];
    }

    /**
     * Portal receipt check: the transaction (and, for a grouped receipt, EVERY transaction of the group)
     * must belong to a fee row of this student. The receipt PDF itself has no owner check.
     */
    public function ownsReceipt(int $studentId, int $transactionId): bool
    {
        $txn = Transaction::with('studentFee')->find($transactionId);

        if (!$txn || !$txn->studentFee || (int) $txn->studentFee->student_id !== $studentId) {
            return false;
        }

        if (!$txn->payment_group_id) {
            return true;
        }

        return !Transaction::where('payment_group_id', $txn->payment_group_id)
            ->where(function ($q) use ($studentId) {
                $q->whereNull('student_fee_id')
                    ->orWhereDoesntHave('studentFee', fn($s) => $s->where('student_id', $studentId));
            })
            ->exists();
    }

    // Current year's billing setting when 1Bill is enabled and a biller code is saved, else null (everything stays as before)
    public function onebillSetting(): ?BillingSetting
    {
        $row = $this->billingRow();

        return $row && $row->onebill_enabled && $row->onebill_biller_code ? $row : null;
    }

    // 1Bill number = biller code (4-6 digits) + voucher no, left zero-padded to 14 digits (digits only, fixed length)
    public function onebillNumber(BillingSetting $setting, int $voucherNo): string
    {
        $biller = preg_replace('/\D/', '', (string) $setting->onebill_biller_code);

        return $biller . str_pad((string) $voucherNo, 14 - strlen($biller), '0', STR_PAD_LEFT);
    }

    // 1Bill switched on or biller code changed: every unpaid voucher gets the new number (no recalculation; paid / cancelled are never touched)
    public function refreshOneBillNumbers(): void
    {
        $setting = $this->onebillSetting();

        if (!$setting) {
            return;
        }

        FeeVoucher::where('status', 'unpaid')->select(['id', 'voucher_no', 'consumer_no'])->chunkById(500, function ($vouchers) use ($setting) {
            foreach ($vouchers as $voucher) {
                $number = $this->onebillNumber($setting, $voucher->voucher_no);

                if ($voucher->consumer_no !== $number) {
                    FeeVoucher::where('id', $voucher->id)->update(['consumer_no' => $number]);
                }
            }
        });
    }

    // Billing setting row of the current academic year (null when missing)
    private function billingRow(): ?BillingSetting
    {
        $yearId = AcademicYear::where('is_current', 1)->value('id');

        return $yearId ? BillingSetting::where('academic_year_id', $yearId)->first() : null;
    }

    /**
     * Voucher amounts of one student for month $month (shared by generate and refreshUnpaid).
     * Current heads = unpaid / partial rows of the month; arrears = earlier months (+ their pending late fee).
     * The month's own late fee is what applies after the due date: only when no late fee was paid for it yet.
     */
    private function calculate(int $studentId, string $month): array
    {
        $rows      = StudentFees::with('fines')->where('student_id', $studentId)->where('status', '!=', 'excluded')->orderBy('id')->get();
        $monthRows = $rows->filter(fn($f) => $this->monthOf($f) === $month);
        $current   = $monthRows->whereIn('status', ['unpaid', 'partial']);
        $earlier   = $rows->whereIn('status', ['unpaid', 'partial'])->filter(fn($f) => $this->monthOf($f) < $month);

        $feeAmount = (float) $current->sum('amount');
        $discount  = (float) $current->sum('discount');
        $balance   = $feeAmount - $discount - (float) $current->sum('paid_amount');
        $arrears   = $this->arrears($studentId, $month)['total'];

        $s       = $this->lateFeeSetting();
        $lateFee = 0.0;
        if ($s['amount'] > 0 && $s['from_month'] && $month >= $s['from_month'] && $current->isNotEmpty()
            && !$monthRows->contains(fn($f) => $f->fines->isNotEmpty())) {
            $lateFee = (float) $s['amount'];
        }

        $before = round($balance + $arrears, 2);

        if ($current->isNotEmpty()) {
            $dueDate = $current->map(fn($f) => $f->due_date->toDateString())->min();
        } else {
            $dueDay  = (int) ($this->billingRow()?->fee_due_day ?: 10);
            $dueDate = Carbon::createFromFormat('Y-m-d', $month . '-01')->day($dueDay)->toDateString();
        }

        return [
            'fee_amount'        => round($feeAmount, 2),
            'discount'          => round($discount, 2),
            'arrears'           => round($arrears, 2),
            'late_fee'          => round($lateFee, 2),
            'amount_before_due' => $before,
            'amount_after_due'  => round($before + $lateFee, 2),
            'due_date'          => $dueDate,
            'student_fee_ids'   => $current->pluck('id')->merge($earlier->pluck('id'))->values()->all(),
            'payable'           => $before,
        ];
    }

    // Amount in words for the voucher (Pakistani scale: crore, lakh, thousand), whole rupees only
    private function amountInWords(float $amount): string
    {
        $n = (int) round($amount);

        if ($n <= 0) {
            return 'Zero Rupees Only';
        }

        $parts = [];
        foreach ([[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand']] as [$size, $label]) {
            $chunk = intdiv($n, $size);
            if ($chunk > 0) {
                $parts[] = $this->wordsBelowThousand($chunk) . ' ' . $label;
                $n      -= $chunk * $size;
            }
        }
        if ($n > 0) {
            $parts[] = $this->wordsBelowThousand($n);
        }

        return implode(' ', $parts) . ' Rupees Only';
    }

    private function wordsBelowThousand(int $n): string
    {
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve',
            'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

        $words = [];
        if ($n >= 100) {
            $words[] = $ones[intdiv($n, 100)] . ' Hundred';
            $n      %= 100;
        }
        if ($n >= 20) {
            $words[] = $tens[intdiv($n, 10)] . ($n % 10 ? '-' . $ones[$n % 10] : '');
        } elseif ($n > 0) {
            $words[] = $ones[$n];
        }

        return implode(' ', $words);
    }

    /**
     * Pending late fee per month from one student's rows ($fined = ids of rows that already carry a student_fee_fines record).
     * Rules: amount > 0, month >= cutoff, month has an unpaid/partial row, earliest of their due dates < today, month not fined yet.
     * The fee is stored against the month's lowest-id unpaid/partial row.
     */
    private function computePending(Collection $studentRows, array $fined): Collection
    {
        $s       = $this->lateFeeSetting();
        $pending = collect();

        if ($s['amount'] <= 0 || !$s['from_month']) {
            return $pending;
        }

        $today = today()->toDateString();

        foreach ($studentRows->groupBy(fn($f) => $this->monthOf($f)) as $month => $monthRows) {
            if ($month < $s['from_month']) {
                continue;
            }

            if ($monthRows->contains(fn($f) => in_array($f->id, $fined))) {
                continue;
            }

            $unpaid = $monthRows->whereIn('status', ['unpaid', 'partial']);
            if ($unpaid->isEmpty()) {
                continue;
            }

            $dueDate = $unpaid->map(fn($f) => $f->due_date->toDateString())->min();
            if ($dueDate >= $today) {
                continue;
            }

            $pending[$month] = (object) [
                'month'          => $month,
                'due_date'       => $dueDate,
                'amount'         => $s['amount'],
                'student_fee_id' => $unpaid->sortBy('id')->first()->id,
            ];
        }

        return $pending;
    }
}
