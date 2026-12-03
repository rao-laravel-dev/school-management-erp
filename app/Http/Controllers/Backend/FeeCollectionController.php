<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\BankAccount;
use App\Models\DiscountPolicy;
use App\Models\StudentDiscount;
use App\Services\BillingService;
use App\Models\FeeType;
use App\Models\FeeVoucher;
use App\Models\SchoolClass;
use App\Models\SiteSetting;
use App\Models\Student;
use App\Models\StudentFees;
use App\Models\TeacherAssignment;
use App\Models\Transaction;
use App\Http\Requests\ExtendFeeDueDateRequest;
use App\Services\BillingNotifier;
use App\Services\FeeVoucherService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class FeeCollectionController extends Controller
{
    // Part A: Class/Section-wise student list
    public function index(Request $request)
    {
        $schoolClasses = SchoolClass::where('status', 1)->get();

        $classId   = $request->query('class_id');
        $sectionId = $request->query('section_id');
        $keyword   = $request->query('keyword');

        $sections = collect();
        if ($classId) {
            $class    = SchoolClass::find($classId);
            $sections = $class
                ? $class->mappedSections()->where('school_class_section.status', 1)->get()
                : collect();
        }

        $students = collect();

        // Promote ke baad purane saal ki row dobara na aaye (gap class = pichla session); current session nahi = purana behaviour
        $sessionId = $this->getActiveSessionId();
        $sessionScope = fn($q) => $q->when($sessionId, fn($q2) => $q2->where(fn($w) => AcademicYear::whereCurrentOrGap($w)));

        if ($keyword) {
            // Keyword search: poori school, class/section filter ignore
            $studentsQuery = Student::query()
                ->whereIn('status', [1, Student::STATUS_LEFT]) // School Left bhi: baqi dues collect ho sakein; old: ->where('status', 1) // 👈 sirf approved students
                ->with(['enrollments' => function ($q) use ($sessionScope) {
                    $sessionScope($q);
                    $q->with(['schoolClass', 'section']);
                }, 'parent'])
                ->where(function ($q) use ($keyword, $sessionScope) {
                    $q->where('admission_no', 'like', "%{$keyword}%")
                        ->orWhere('first_name', 'like', "%{$keyword}%")
                        ->orWhere('last_name', 'like', "%{$keyword}%")
                        ->orWhereHas('parent', function ($q2) use ($keyword) {
                            $q2->where('father_phone', 'like', "%{$keyword}%");
                        })
                        ->orWhereHas('enrollments', function ($q2) use ($keyword, $sessionScope) {
                            $sessionScope($q2);
                            $q2->where('roll_no', 'like', "%{$keyword}%");
                        });
                });

            $students = $studentsQuery->get()->map(function ($student) {
                $student->fee_balance = StudentFees::where('student_id', $student->id)
                    ->where('status', '!=', 'excluded')
                    ->selectRaw('COALESCE(SUM(amount - discount - paid_amount), 0) as balance')
                    ->value('balance');
                return $student;
            });
        } elseif ($classId) {
            // Class/Section filter: sirf selected class pe
            $studentsQuery = Student::query()
                ->whereIn('status', [1, Student::STATUS_LEFT]) // School Left bhi: baqi dues collect ho sakein; old: ->where('status', 1) // 👈 sirf approved students
                ->whereHas('enrollments', function ($q) use ($classId, $sectionId, $sessionScope) {
                    $sessionScope($q);
                    $q->where('class_id', $classId);
                    if ($sectionId) $q->where('section_id', $sectionId);
                })
                ->with(['enrollments' => function ($q) use ($classId, $sectionId, $sessionScope) {
                    $sessionScope($q);
                    $q->where('class_id', $classId);
                    if ($sectionId) $q->where('section_id', $sectionId);
                }, 'parent']);

            $students = $studentsQuery->get()->map(function ($student) {
                $student->fee_balance = StudentFees::where('student_id', $student->id)
                    ->where('status', '!=', 'excluded')
                    ->selectRaw('COALESCE(SUM(amount - discount - paid_amount), 0) as balance')
                    ->value('balance');
                return $student;
            });
        }

        return view('admin.fee_collection.index', compact(
            'schoolClasses',
            'sections',
            'students',
            'classId',
            'sectionId',
            'keyword'
        ));
    }
    // End Method

    // AJAX: class change -> sections load
    public function getSections($classId)
    {
        $class    = SchoolClass::findOrFail($classId);
        $sections = $class->mappedSections()
            ->where('school_class_section.status', 1)
            ->get(['sections.id', 'sections.name']);

        return response()->json($sections);
    }

    // Part B: Individual student fee detail
    public function show($studentId)
    {
        $student = Student::with(['user', 'currentEnrollment.schoolClass', 'currentEnrollment.section', 'parent', 'category'])
            ->findOrFail($studentId);

        // 👇 Class Teacher fetch karein current enrollment ke hisab se
        $classTeacher = null;
        if ($student->currentEnrollment) {
            $assignment = TeacherAssignment::with('teacher')
                ->where('class_id', $student->currentEnrollment->class_id)
                ->where('section_id', $student->currentEnrollment->section_id)
                ->where('academic_year_id', $student->currentEnrollment->academic_year_id)
                ->first();

            $classTeacher = $assignment->teacher ?? null;
        }

        // 'fines' + excluded rows' 'transactions': trash (Ungenerate) button ki isDeletable() check ke liye, bina N+1
        $fees = StudentFees::with('feeType', 'transactions', 'feeAssignment', 'fines')
            ->withSum('transactions as concession_sum', 'discount') // Paid cell = cash, concession shown apart
            ->where('student_id', $student->id)
            ->where('status', '!=', 'excluded')
            ->orderByDesc('due_date')
            ->get();

        $excludedFees = StudentFees::with('feeType', 'feeAssignment', 'transactions', 'fines')
            ->where('student_id', $student->id)
            ->where('status', 'excluded')
            ->orderByDesc('due_date')
            ->get();

        $bankAccounts = BankAccount::all();

        // Late fee (runtime) + arrears of earlier months
        $feeService = app(FeeVoucherService::class);
        $lateFees   = $feeService->pendingLateFees($student->id)->get($student->id, collect())->values();
        // old (only months before the current month, differed from the ledger Defaulter badge):
        // $arrears    = $feeService->arrears($student->id, now()->format('Y-m'));
        $arrears    = $feeService->overdue($student->id);   // same rule as the Student Ledger Defaulter badge

        // Vouchers card (only for users who can generate / print them)
        $vouchers = auth()->user()->can('manage-fee-vouchers')
            ? FeeVoucher::where('student_id', $student->id)->orderByDesc('period')->get()
            : collect();

        // Hint under the Previous Dues badge: late fee starts at Fees From Month; shown only when the student has older open rows
        $lateSetting         = $feeService->lateFeeSetting();
        $lateFeeFromMonth    = ($lateSetting['amount'] > 0 && $lateSetting['from_month']) ? $lateSetting['from_month'] : null;
        $hasRowsBeforeCutoff = $lateFeeFromMonth && $fees->whereIn('status', ['unpaid', 'partial'])
            ->contains(fn($f) => $feeService->monthOf($f) < $lateFeeFromMonth);

        // 1Bill No column in the vouchers card only while 1Bill is enabled
        $onebillEnabled = (bool) $feeService->onebillSetting();

        // return view('admin.fee_collection.show', compact('student', 'fees', 'bankAccounts', 'excludedFees', 'classTeacher', 'lateFees', 'arrears', 'vouchers'));
        return view('admin.fee_collection.show', compact('student', 'fees', 'bankAccounts', 'excludedFees', 'classTeacher', 'lateFees', 'arrears', 'vouchers', 'onebillEnabled', 'lateFeeFromMonth', 'hasRowsBeforeCutoff'));
    }

    // Collect payment against one fee record
    public function pay(Request $request, $studentFeeId)
    {
        $fee     = StudentFees::findOrFail($studentFeeId);
        $balance = $fee->amount - $fee->discount - $fee->paid_amount;

        // Pending late fee of this fee's month is paid first (part of the max amount)
        $feeService = app(FeeVoucherService::class);
        $month      = $feeService->monthOf($fee);
        $late       = $feeService->pendingLateFees($fee->student_id)->get($fee->student_id, collect())->get($month);
        $lateFee    = $late ? (float) $late->amount : 0.0;
        // Concession (give-fee-concession): paid + concession <= balance; late fee is never concessioned (paid in cash first)
        $concession = (float) $request->input('concession', 0);
        if ($concession > 0 && !$request->user()->can('give-fee-concession')) {
            return response()->json(['message' => 'You are not allowed to give a concession.'], 403);
        }
        $maxAmount  = $balance + $lateFee - $concession;
        $minAmount  = $lateFee > 0 ? $lateFee : ($concession > 0 ? 0 : 0.01);

        $validator = Validator::make($request->all(), [
            'amount'            => "required|numeric|min:{$minAmount}|max:{$maxAmount}",
            'concession'        => "nullable|numeric|min:0|max:{$balance}",
            'concession_reason' => $concession > 0 ? 'required|string|max:255' : 'nullable|string|max:255',
            'keep_monthly'      => 'nullable|boolean',
            'payment_method'    => 'required|in:cash,cheque,bank_transfer,easypaisa,jazzcash,card',
            'bank_account_id'   => 'required_unless:payment_method,cash|nullable|exists:bank_accounts,id',
            'reference_no'      => 'nullable|string|max:100',
            'note'              => 'nullable|string',
        ], ($lateFee > 0 ? ['amount.min' => "Amount must cover the late fee Rs {$lateFee} first."] : [])
            + ['concession_reason.required' => 'Please enter the concession reason.']);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        /** @var \App\Models\Transaction $transaction */
        $transaction = null; // 👈 bahar declare kiya
        $groupId     = null;
        $lateCharged = 0.0;

        $keepMessage = null;

        DB::transaction(function () use ($fee, $request, &$transaction, $feeService, $month, $lateFee, &$groupId, &$lateCharged, $concession, &$keepMessage) {
            if ($lateFee > 0) {
                $lateCharged = $feeService->collectLateFees($fee->student_id, [$month], $request->only(['payment_method', 'bank_account_id', 'reference_no']), $groupId);
                if (abs($lateCharged - $lateFee) > 0.001) {
                    throw ValidationException::withMessages(['amount' => 'Late fee has changed, please reload the page.']);
                }
            }

            $payAmount = $request->amount - $lateCharged; // cash for the fee itself
            if ($payAmount <= 0 && $concession <= 0) {
                $feeService->refreshUnpaid($fee->student_id); // late fee paid: unpaid voucher drops it
                return; // only the late fee was paid
            }

            // paid_amount = cash + concession (settled); the transaction keeps cash in amount and concession in discount
            $fee->paid_amount += $payAmount + $concession;

            $payable = $fee->amount - $fee->discount;
            $fee->status = $fee->paid_amount >= $payable
                ? 'paid'
                : ($fee->paid_amount > 0 ? 'partial' : 'unpaid');
            $fee->save();

            $isCash = $request->payment_method === 'cash';

            // 🔥 Cash ho to "Cash in Hand" account dhoondo, warna jo select kiya wahi
            $bankAccountId = $isCash
                ? BankAccount::where('bank_type', 'cash')->value('id')
                : $request->bank_account_id;

            $transaction = Transaction::create([
                'payment_group_id' => $groupId, // late fee ke saath ek receipt (null = pehle jaisa)
                'bank_account_id'  => $bankAccountId,
                'user_id'          => auth()->id(),
                'student_fee_id'   => $fee->id,
                'type'             => 'income',
                'category'         => 'fee',
                'amount'           => $payAmount,
                'discount'         => $concession,
                'payment_method'   => $request->payment_method,
                'reference_no'     => $request->reference_no,
                'transaction_date' => now(),
                'note'             => trim($request->note . ($concession > 0 ? ' | Concession: ' . $request->concession_reason : ''), ' |'),
            ]);

            if ($bankAccountId && $payAmount > 0) {
                BankAccount::where('id', $bankAccountId)
                    ->increment('current_balance', $payAmount); // concession is not cash
            }

            // "Keep as monthly fee": custom concession for the next months (same transaction)
            if ($request->boolean('keep_monthly')) {
                $keepMessage = $this->keepAsMonthlyFee($fee, $payAmount, $concession, $request->concession_reason);
            }

            $feeService->refreshUnpaid($fee->student_id); // unpaid voucher follows the new balance
        });

        // Parent (+ admin copy agar actor admin nahi) ko notification; receipt id = group id ya transaction id
        $receiptId = $groupId ?: ($transaction ? $transaction->id : null);
        if ($receiptId) {
            app(BillingNotifier::class)->feePaid($receiptId, auth()->user());
        }

        return response()->json([
            'message'        => $keepMessage ?: 'Payment collected successfully.',
            'paid_amount'    => number_format($fee->paid_amount, 2),
            'balance'        => number_format($fee->amount - $fee->discount - $fee->paid_amount, 2),
            'status'         => $fee->status,
            'late_fee'       => $lateCharged,
            'transaction_id' => $groupId ?: $transaction->id, // 👈 sirf ye add karna kaafi hai
        ]);
    }
    // End Method

    public function bulkPay(Request $request)
    {
        $ids = array_filter(explode(',', $request->fee_ids));

        $fees = StudentFees::whereIn('id', $ids)->get();

        if ($fees->isEmpty()) {
            return response()->json(['message' => 'No fees selected.'], 422);
        }

        $totalBalance = $fees->sum(fn($fee) => $fee->amount - $fee->discount - $fee->paid_amount);

        // Pending late fee of every month in the selection (once per month) is paid first
        $feeService  = app(FeeVoucherService::class);
        $pendingAll  = $feeService->pendingLateFees($fees->pluck('student_id')->unique()->all());
        $lateMonths  = []; // student_id => [month, ...]
        $lateTotal   = 0.0;
        foreach ($fees->filter(fn($fee) => $fee->amount - $fee->discount - $fee->paid_amount > 0)->groupBy('student_id') as $studentId => $group) {
            $pending = $pendingAll->get($studentId, collect());
            foreach ($group->map(fn($fee) => $feeService->monthOf($fee))->unique() as $month) {
                if ($pending->has($month)) {
                    $lateMonths[$studentId][] = $month;
                    $lateTotal += (float) $pending[$month]->amount;
                }
            }
        }
        // Concession (give-fee-concession): cash + concession <= total balance; late fee is paid in cash first
        $concession = (float) $request->input('concession', 0);
        if ($concession > 0 && !$request->user()->can('give-fee-concession')) {
            return response()->json(['message' => 'You are not allowed to give a concession.'], 403);
        }
        $maxAmount = $totalBalance + $lateTotal - $concession;
        $minAmount = $lateTotal > 0 ? $lateTotal : ($concession > 0 ? 0 : 0.01);

        $validator = Validator::make($request->all(), [
            'fee_ids'           => 'required|string',
            'amount'            => "required|numeric|min:{$minAmount}|max:{$maxAmount}",
            'concession'        => "nullable|numeric|min:0|max:{$totalBalance}",
            'concession_reason' => $concession > 0 ? 'required|string|max:255' : 'nullable|string|max:255',
            'payment_method'    => 'required|in:cash,cheque,bank_transfer,easypaisa,jazzcash,card',
            'bank_account_id'   => 'required_unless:payment_method,cash|nullable|exists:bank_accounts,id',
            'reference_no'      => 'nullable|string|max:100',
            'note'              => 'nullable|string',
        ], ($lateTotal > 0 ? ['amount.min' => "Amount must cover the late fee Rs {$lateTotal} first."] : [])
            + ['concession_reason.required' => 'Please enter the concession reason.']);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $isCash      = $request->payment_method === 'cash';
        $remaining   = (float) $request->amount;
        $updatedFees = [];
        $groupId     = null;
        $lateCharged = 0.0;

        $remainingConc = $concession; // concession still to spread over the rows (cash first, then concession, per row)

        DB::transaction(function () use ($fees, $request, $isCash, &$remaining, &$remainingConc, &$updatedFees, &$groupId, $feeService, $lateMonths, $lateTotal, &$lateCharged) {
            // Late fee pehle: ek group id ban jata hai, fee transactions usi group mein jate hain
            foreach ($lateMonths as $studentId => $months) {
                $lateCharged += $feeService->collectLateFees($studentId, $months, $request->only(['payment_method', 'bank_account_id', 'reference_no']), $groupId);
            }
            if (abs($lateCharged - $lateTotal) > 0.001) {
                throw ValidationException::withMessages(['amount' => 'Late fee has changed, please reload the page.']);
            }
            $remaining -= $lateCharged;

            // 🔥 Cash account ID ek hi baar nikal lo (loop se pehle)
            $cashAccountId = BankAccount::where('bank_type', 'cash')->value('id');

            // Admission Fees ko hamesha priority — phir baaki due-date se
            $sortedFees = $fees->sortBy(function ($fee) {
                $isAdmission = strtolower($fee->feeType->name ?? '') === 'admission fees';
                return $isAdmission ? '0000-00-00' : $fee->due_date;
            });

            foreach ($sortedFees as $fee) {
                if ($remaining <= 0 && $remainingConc <= 0) {
                    break;
                }

                $feeBalance = $fee->amount - $fee->discount - $fee->paid_amount;
                if ($feeBalance <= 0) {
                    continue;
                }

                $payNow  = min($remaining, $feeBalance);
                $concNow = min($remainingConc, $feeBalance - $payNow);
                if ($payNow <= 0 && $concNow <= 0) {
                    continue;
                }

                $fee->paid_amount += $payNow + $concNow; // settled = cash + concession

                $payable = $fee->amount - $fee->discount;
                $fee->status = $fee->paid_amount >= $payable
                    ? 'paid'
                    : ($fee->paid_amount > 0 ? 'partial' : 'unpaid');
                $fee->save();

                // 🔥 bank_account_id ab cash ke liye bhi set hoga
                $bankAccountId = $isCash ? $cashAccountId : $request->bank_account_id;

                $transaction = Transaction::create([
                    'payment_group_id' => $groupId,
                    'bank_account_id'  => $bankAccountId,
                    'user_id'          => auth()->id(),
                    'student_fee_id'   => $fee->id,
                    'type'             => 'income',
                    'category'         => 'fee',
                    'amount'           => $payNow,
                    'discount'         => $concNow,
                    'payment_method'   => $request->payment_method,
                    'reference_no'     => $request->reference_no,
                    'transaction_date' => now(),
                    'note'             => trim($request->note . ($concNow > 0 ? ' | Concession: ' . $request->concession_reason : ''), ' |'),
                ]);

                if ($groupId === null) {
                    $groupId = $transaction->id;
                    $transaction->payment_group_id = $groupId;
                    $transaction->save();
                } else {
                    $transaction->payment_group_id = $groupId;
                    $transaction->save();
                }

                if ($bankAccountId && $payNow > 0) {
                    BankAccount::where('id', $bankAccountId)
                        ->increment('current_balance', $payNow); // concession is not cash
                }

                $remaining     -= $payNow;
                $remainingConc -= $concNow;

                $updatedFees[] = [
                    'id'          => $fee->id,
                    'paid_amount' => number_format($fee->paid_amount, 2),
                    'balance'     => number_format($fee->amount - $fee->discount - $fee->paid_amount, 2),
                    'status'      => $fee->status,
                    'receipt_id'     => $groupId, // 👈 ye add karo — bulk case mein group id hi receipt id hai
                ];
            }

            $feeService->refreshUnpaid($fees->pluck('student_id')->unique()->all()); // unpaid vouchers follow the new balances
        });

        // One notification per parent for the whole receipt (siblings in one payment = one bell)
        if ($groupId) {
            app(BillingNotifier::class)->feePaid($groupId, auth()->user());
        }

        return response()->json([
            'message'    => 'Payment collected successfully.',
            'fees'       => $updatedFees,
            'late_fee'   => $lateCharged,
            'receipt_id' => $groupId,
        ]);
    }
    // End Method

    // Fee ko N/A mark karna (student ye fee type nahi le raha)
    public function exclude(Request $request, $studentFeeId)
    {
        $fee = StudentFees::findOrFail($studentFeeId);

        if ($fee->status === 'paid') {
            return response()->json(['error' => 'Cannot exclude a paid fee.'], 422);
        }

        if ($fee->paid_amount > 0) {
            return response()->json(['error' => 'Partial payment already made, please adjust/refund first.'], 422);
        }

        if ($fee->fines()->exists()) {
            return response()->json(['error' => 'Late fee already paid on this fee.'], 422);
        }

        DB::transaction(function () use ($fee, $request) {
            $fee->update([
                'status'          => 'excluded',
                'excluded_by'     => auth()->id(),
                'excluded_reason' => $request->input('reason'),
            ]);

            app(FeeVoucherService::class)->refreshUnpaid($fee->student_id); // voucher drops this row (all rows excluded = cancelled)
        });

        return response()->json(['message' => 'Fee marked as N/A successfully.']);
    }
    // End Method

    // Excluded fee ko wapis unpaid state me le aana
    public function reassign($studentFeeId)
    {
        $fee = StudentFees::findOrFail($studentFeeId);

        if ($fee->status !== 'excluded') {
            return response()->json(['error' => 'This fee is not excluded.'], 422);
        }

        DB::transaction(function () use ($fee) {
            $fee->update([
                'status'          => 'unpaid',
                'excluded_by'     => null,
                'excluded_reason' => null,
            ]);

            // Restore = current structure amount + current discounts (excluded rows have no payment)
            app(BillingService::class)->recalcRow($fee);

            app(FeeVoucherService::class)->refreshUnpaid($fee->student_id); // unpaid voucher picks this row up again
        });

        return response()->json(['message' => 'Fee restored successfully.']);
    }
    // End Method

    /**
     * "Keep as monthly fee": call inside pay()'s DB::transaction() after the row was saved.
     * Custom Concession (fixed) for this student + fee type = A - other discounts - P, so the next months' payable = P.
     * One student_discounts row per student + policy: ticking again updates it. Returns the toastr message.
     */
    private function keepAsMonthlyFee(StudentFees $fee, float $cashPaid, float $concession, ?string $reason): string
    {
        $fee->load('feeType', 'feeStructure', 'feeAssignment', 'student');
        $type = $fee->feeType;

        if (!request()->user()->can('give-fee-concession') || !$type || $type->frequency !== 'monthly' || !$type->is_discountable) {
            throw ValidationException::withMessages(['keep_monthly' => 'Keep as monthly fee is only for discountable monthly fees.']);
        }

        // The row must be fully settled by this payment (cash + concession), otherwise "monthly fee P" has no meaning
        if ($fee->status !== 'paid') {
            throw ValidationException::withMessages(['keep_monthly' => 'Keep as monthly fee needs this fee to be fully settled by this payment.']);
        }

        $billing = app(BillingService::class);
        $source  = $fee->feeAssignment ?: $fee->feeStructure;
        $amount  = (float) $source->amount; // structure amount A

        $policy = DiscountPolicy::firstOrCreate(
            ['name' => DiscountPolicy::CUSTOM_CONCESSION, 'fee_type_id' => $fee->fee_type_id],
            ['policy_type' => 'other', 'discount_type' => 'fixed', 'discount_value' => 0, 'status' => 1]
        );
        if (!$policy->status) {
            throw ValidationException::withMessages(['keep_monthly' => 'The Custom Concession policy is inactive.']);
        }

        // Other (non custom) active discounts of this student for this fee type
        $others = $billing->activeDiscounts(collect([$fee->student_id]), $source)->get($fee->student_id, collect())
            ->reject(fn($sd) => $sd->discountPolicy->name === DiscountPolicy::CUSTOM_CONCESSION);
        $other  = $billing->discountFor($others, $source);

        $custom = round($amount - $other - $cashPaid, 2);
        if ($custom <= 0) {
            throw ValidationException::withMessages(['keep_monthly' => 'Monthly fee must be less than Rs ' . number_format($amount - $other, 2) . '.']);
        }

        StudentDiscount::updateOrCreate(
            ['student_id' => $fee->student_id, 'discount_policy_id' => $policy->id],
            ['amount' => $custom, 'status' => 1, 'remarks' => $reason, 'approved_by' => auth()->id()]
        );

        // Already generated future (unpaid) rows follow; this paid row keeps its concession
        $billing->recalcStudents([$fee->student_id], $fee->fee_type_id);

        $name = trim(($fee->student->first_name ?? '') . ' ' . ($fee->student->last_name ?? ''));

        return 'Monthly fee for ' . $name . ' set to Rs ' . number_format($cashPaid, 2) . ' from next month.';
    }

    // Ungenerate ek row: sirf jis par payment / transaction / late fee nahi. Unpaid voucher refresh ya cancel hota hai.
    public function destroyRow($studentFeeId)
    {
        $deleted = DB::transaction(function () use ($studentFeeId) {
            $fee = StudentFees::lockForUpdate()->findOrFail($studentFeeId);

            if (!$fee->isDeletable()) {
                return false;
            }

            $studentId = $fee->student_id;
            $fee->delete();

            app(FeeVoucherService::class)->refreshUnpaid($studentId); // voucher drops this row (nothing open left = cancelled)

            return true;
        });

        if (!$deleted) {
            return response()->json(['error' => 'This fee already has a payment or late fee and cannot be deleted.'], 422);
        }

        return response()->json(['message' => 'Fee row deleted successfully.']);
    }
    // End Method

    public function receipt($transactionId)
    {
        $transaction = Transaction::with([
            'studentFee.student.currentEnrollment.schoolClass',
            'studentFee.student.currentEnrollment.section',
            'studentFee.feeType',
            'studentFee.feeAssignment',
            'bankAccount',
            'user',
        ])->findOrFail($transactionId);

        $transactions = $transaction->payment_group_id
            ? Transaction::with(['studentFee.feeType', 'studentFee.feeAssignment', 'bankAccount', 'user'])
            ->where('payment_group_id', $transaction->payment_group_id)
            ->orderBy('id')
            ->get()
            : collect([$transaction]);

        // 👇 NAYA — har transaction ke waqt ka sahi (snapshot) balance
        $balanceAsOf = [];
        foreach ($transactions as $txn) {
            // Late fee transactions (fine > 0) are not part of the fee balance
            // cash (amount) + concession (discount) settled up to this receipt line
            $paidUpToThis = Transaction::where('student_fee_id', $txn->studentFee->id)
                ->where('id', '<=', $txn->id)
                ->where('fine', 0)
                ->selectRaw('COALESCE(SUM(amount + discount), 0) as settled')
                ->value('settled');

            $feeAmount   = $txn->studentFee->amount ?? 0;
            $feeDiscount = $txn->studentFee->discount ?? 0;

            $balanceAsOf[$txn->id] = $txn->fine > 0 ? 0 : max($feeAmount - $feeDiscount - $paidUpToThis, 0);
        }

        $rowCount   = $transactions->count();
        $baseHeight = 260;
        $rowHeight  = 16;
        $pdfHeight  = $baseHeight + ($rowCount * $rowHeight);

        $school = SiteSetting::current();

        $pdf = Pdf::loadView('admin.fee_collection.receipt_pdf', [
            'transactions' => $transactions,
            'student'      => $transaction->studentFee->student,
            'balanceAsOf'  => $balanceAsOf, // 👈 naya
            'school'       => $school,
            'logo'         => app(FeeVoucherService::class)->logoDataUri($school),
        ])->setPaper([0, 0, 842, $pdfHeight])->setOption(['enable_font_subsetting' => true]);

        return $pdf->stream('receipt-' . $transaction->id . '.pdf');
    }
    // End Method

    // All receipts (transactions) of ONE fee row, for the Receipts modal on the Collect Fees page (JSON, read-only)
    public function receipts($studentFeeId)
    {
        $fee = StudentFees::findOrFail($studentFeeId);

        $transactions = Transaction::with('user')
            ->where('student_fee_id', $fee->id)
            ->where('category', 'fee')
            ->orderBy('id')
            ->get();

        // Same formula as receipt() $balanceAsOf: fee amount - discount - (cash + concession settled up to this receipt); late fee txn has no due
        $settled = 0.0;
        $items   = [];
        foreach ($transactions as $t) {
            $isLate = (float) $t->fine > 0;
            if (!$isLate) {
                $settled += (float) $t->amount + (float) $t->discount;
            }

            $items[] = [
                'receipt_no'  => $t->payment_group_id ?: $t->id,
                'date'        => $t->transaction_date->format('d-m-Y'),
                'cash'        => $isLate ? 0 : (float) $t->amount,
                'concession'  => (float) $t->discount,
                'fine'        => (float) $t->fine,
                'due_after'   => $isLate ? null : max((float) $fee->amount - (float) $fee->discount - $settled, 0),
                'mode'        => $t->payment_method,
                'received_by' => $t->user->name ?? '-',
                'print_url'   => route('fees.collect.receipt', $t->id),
            ];
        }

        return response()->json(['receipts' => $items]);
    }
    // End Method

    // Extend due date of a student's unpaid fees of one month (late fee of that month goes away)
    public function extendDueDate(ExtendFeeDueDateRequest $request, $studentId)
    {
        $student = Student::findOrFail($studentId);

        $updated = app(FeeVoucherService::class)->extendDueDate($student->id, $request->month, $request->due_date);

        if ($updated === 0) {
            return response()->json(['message' => 'No unpaid fees in this month with an earlier due date.'], 422);
        }

        return response()->json(['message' => 'Due date extended successfully.']);
    }
    // End Method

    public function report(Request $request)
    {
        $from = $request->query('from', now()->startOfMonth()->toDateString());
        $to   = $request->query('to', now()->toDateString());

        $todayTotal = Transaction::where('type', 'income')->where('category', 'fee')
            ->whereDate('transaction_date', now()->toDateString())->sum('amount');

        $monthTotal = Transaction::where('type', 'income')->where('category', 'fee')
            ->whereBetween('transaction_date', [
                now()->startOfMonth()->toDateString(),
                now()->endOfMonth()->toDateString(),
            ])->sum('amount');

        $rangeQuery = Transaction::with(['studentFee.feeType', 'studentFee.student' => fn($q) => $q->withTrashed(), 'bankAccount', 'user'])
            ->where('type', 'income')->where('category', 'fee')
            ->whereBetween('transaction_date', [$from, $to]);

        $rangeTotal = (clone $rangeQuery)->sum('amount');

        $modeBreakdown = (clone $rangeQuery)
            ->selectRaw('payment_method, SUM(amount) as total')
            ->groupBy('payment_method')->pluck('total', 'payment_method');

        $rawTransactions = $rangeQuery->orderByDesc('transaction_date')->orderByDesc('id')->get();

        // Un students ki IDs jinki is range me payment aayi hai
        $paidStudentIds = $rawTransactions->pluck('studentFee.student_id')->unique();

        // Un students ki SAARI pending/partial fees ek sath fetch (N+1 se bachne ke liye)
        $pendingFeesByStudent = StudentFees::with('feeType')
            ->whereIn('student_id', $paidStudentIds)
            ->whereIn('status', ['unpaid', 'partial'])
            ->get()
            ->map(function ($fee) {
                $fee->pending_amount = $fee->amount - $fee->discount - $fee->paid_amount;
                return $fee;
            })
            ->groupBy('student_id');

        // Student_id se group — ek student ki ek hi row (poori date range ke andar)
        $transactions = $rawTransactions
            ->groupBy(fn($txn) => $txn->studentFee->student_id)
            ->map(function ($group) use ($pendingFeesByStudent) {
                $first = $group->first();
                $studentId = $first->studentFee->student_id;
                return (object) [
                    'student'    => $first->studentFee->student,
                    'amount'     => $group->sum('amount'),
                    'modes'      => $group->pluck('payment_method')->unique()->map(fn($m) => str_replace('_', ' ', $m))->implode(', '),
                    'fee_types'  => $group->pluck('studentFee.feeType.name')->filter()->unique()->implode('|'),
                    'last_date'  => $group->max('transaction_date'),
                    'detail'     => $group->values(),
                    'pending'    => $pendingFeesByStudent->get($studentId, collect())->values(),
                ];
            })->values();

        $feeTypes = FeeType::orderBy('name')->pluck('name', 'id');

        // Due / Outstanding — due_date range filter
        $dueFrom = $request->query('due_from');
        $dueTo   = $request->query('due_to');

        $dueQuery = StudentFees::with(['student' => fn($q) => $q->withTrashed(), 'feeType'])->whereIn('status', ['unpaid', 'partial']);

        if ($dueFrom && $dueTo) {
            $dueQuery->whereBetween('due_date', [$dueFrom, $dueTo]);
        }

        $rawDueFees = $dueQuery->get()->map(function ($fee) {
            $fee->pending_amount = $fee->amount - $fee->discount - $fee->paid_amount;
            $fee->is_overdue = \Carbon\Carbon::parse($fee->due_date)->lt(today());
            return $fee;
        });

        // Due wale students ki IDs
        $dueStudentIds = $rawDueFees->pluck('student_id')->unique();

        // In students ki SAARI fees (paid + unpaid) — modal me full breakdown dikhane ke liye
        $allFeesByStudent = StudentFees::with('feeType')
            ->withSum('transactions as concession_sum', 'discount') // Paid column = cash
            ->whereIn('student_id', $dueStudentIds)
            ->get()
            ->map(function ($fee) {
                $fee->pending_amount = $fee->amount - $fee->discount - $fee->paid_amount;
                $fee->is_overdue = \Carbon\Carbon::parse($fee->due_date)->lt(today());
                return $fee;
            })
            ->groupBy('student_id');

        $dueByStudent = $rawDueFees->groupBy('student_id')->map(function ($group, $studentId) use ($allFeesByStudent) {
            $first = $group->first();
            $allFees = $allFeesByStudent->get($studentId, collect());
            return (object) [
                'student'          => $first->student,
                'total_payable'    => $allFees->sum(fn($f) => $f->amount - $f->discount),
                'total_pending'    => $group->sum('pending_amount'),
                'is_overdue'       => $group->contains('is_overdue', true),
                'nearest_due_date' => $group->min('due_date'),
                'fee_types'        => $group->pluck('feeType.name')->filter()->unique()->implode('|'),
                'detail'           => $allFees->values(), // paid + unpaid dono
            ];
        })->values();

        // Totals hamesha SAB unpaid/partial fees pe based hon (filter se independent)
        $allDueFees = StudentFees::whereIn('status', ['unpaid', 'partial'])->get()->map(function ($fee) {
            $fee->pending_amount = $fee->amount - $fee->discount - $fee->paid_amount;
            $fee->is_overdue = \Carbon\Carbon::parse($fee->due_date)->lt(today());
            return $fee;
        });

        $totalOutstanding = $allDueFees->sum('pending_amount');
        $totalOverdue     = $allDueFees->where('is_overdue', true)->sum('pending_amount');
        $overdueCount     = $allDueFees->where('is_overdue', true)->count();
        $partialCount     = $allDueFees->where('status', 'partial')->count();

        return view('admin.fee_collection.report', compact(
            'todayTotal',
            'monthTotal',
            'rangeTotal',
            'modeBreakdown',
            'transactions',
            'from',
            'to',
            'dueByStudent',
            'totalOutstanding',
            'totalOverdue',
            'overdueCount',
            'partialCount',
            'feeTypes',
            'dueFrom',
            'dueTo'
        ));
    }
    // End Method
}
