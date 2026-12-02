<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Http\Requests\BillingSettingRequest;
use App\Models\AcademicYear;
use App\Models\BankAccount;
use App\Models\BillingSetting;
use App\Models\FeeVoucher;
use App\Models\SchoolClass;
use App\Models\StudentCategory;
use App\Services\BillingService;
use App\Services\FeeVoucherService;
use App\Services\ImageService;
use App\Services\SalarySlipService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BillingSettingController extends Controller
{
    protected BillingService $billing;
    protected SalarySlipService $salary;

    public function __construct(BillingService $billing, SalarySlipService $salary)
    {
        $this->billing = $billing;
        $this->salary  = $salary;
    }

    public function index(Request $request)
    {
        $academicYears = AcademicYear::orderByDesc('start_date')->get();

        $academicYearId = $request->query('academic_year_id');
        if (!$academicYears->contains('id', (int) $academicYearId)) {
            $academicYearId = optional($academicYears->firstWhere('is_current', 1))->id ?: optional($academicYears->first())->id;
        }

        $academicYear   = $academicYears->firstWhere('id', (int) $academicYearId);
        $billingSetting = $academicYear
            ? BillingSetting::firstOrNew(['academic_year_id' => $academicYear->id])
            : new BillingSetting();

        // Naye year ke liye defaults (table defaults sirf save ke baad dikhte hain)
        if (!$billingSetting->exists) {
            $billingSetting->fill([
                'fee_generate_day'    => 1,
                'fee_due_day'         => 10,
                'salary_generate_day' => 1,
                'late_fee_amount'     => 0,
            ]);

            // Voucher PDF settings (logos, payment methods, validity, 2nd consumer line) start from the latest saved year
            $latest = BillingSetting::latest('id')->first();
            if ($latest) {
                $billingSetting->fill($latest->only([
                    'voucher_payment_methods', 'voucher_logos', 'voucher_validity_days',
                    'voucher_consumer_enabled', 'voucher_consumer_label',
                ]));
            }
        }

        $categories   = StudentCategory::where('status', 1)->orderBy('name')->get();
        $bankAccounts = BankAccount::orderBy('bank_name')->get();
        // Generate Now (Student Fees) Class select
        $schoolClasses = SchoolClass::where('status', 1)->orderBy('numeric_name')->get(['id', 'name']);
        // 1Bill secrets kabhi form mein wapas nahi dikhte: sirf status (empty / saved / unreadable)
        $onebillStatus = [];
        foreach (BillingSetting::ONEBILL_SECRETS as $field) {
            $onebillStatus[$field] = $billingSetting->credentialStatus($field);
        }

        $currentMonth   = now()->format('Y-m');
        $feeMonths      = $academicYear ? $this->billing->feeMonths($academicYear) : [];
        // Salary sirf poore hue mahine ki (school-wide: session ke months)
        $salaryMonths   = array_values(array_filter($academicYear ? $this->billing->billingMonths($academicYear) : [], fn($m) => $m < $currentMonth));
        $feeMonthDefault    = in_array($currentMonth, $feeMonths, true) ? $currentMonth : end($feeMonths);
        $salaryMonthDefault = end($salaryMonths);

        return view('admin.billing_settings.index', compact(
            'academicYears',
            'academicYear',
            'billingSetting',
            'feeMonths',
            'salaryMonths',
            'feeMonthDefault',
            'salaryMonthDefault',
            'categories',
            'bankAccounts',
            'onebillStatus',
            'schoolClasses'
        ));
    }

    // public function update(BillingSettingRequest $request)
    // old: public function update(BillingSettingRequest $request, FeeVoucherService $vouchers)
    public function update(BillingSettingRequest $request, FeeVoucherService $vouchers, ImageService $images)
    {
        $data = $request->validated();

        $data['auto_fees']   = $request->boolean('auto_fees');
        $data['auto_salary'] = $request->boolean('auto_salary');
        $data['onebill_enabled'] = $request->boolean('onebill_enabled');
        $data['voucher_consumer_enabled'] = $request->boolean('voucher_consumer_enabled');
        // Label only matters while the second consumer line is on
        if (!$data['voucher_consumer_enabled'] && empty($data['voucher_consumer_label'])) {
            $data['voucher_consumer_label'] = null;
        }

        // Voucher logos: files / remove list never go through fill()
        unset($data['voucher_logos'], $data['remove_voucher_logos']);

        // Secrets fill() se bahar: blank = purani value rakho (khali string NULL ban kar mita deti)
        $secrets = [];
        foreach (BillingSetting::ONEBILL_SECRETS as $field) {
            if (!empty($data[$field])) {
                $secrets[$field] = $data[$field];
            }
            unset($data[$field]);
        }

        // Auto on aur from-month khali ho to current month: catch-up isse pehle ke mahine nahi banata
        if ($data['auto_fees'] && empty($data['fees_from_month'])) {
            $data['fees_from_month'] = now()->format('Y-m');
        }
        if ($data['auto_salary'] && empty($data['salary_from_month'])) {
            $data['salary_from_month'] = now()->format('Y-m');
        }

        $billingSetting = BillingSetting::firstOrNew(['academic_year_id' => $data['academic_year_id']]);
        $billingSetting->fill($data);

        // Voucher logos: keep the existing ones minus the ticked removals, add new uploads (webp, max 10 in total, checked in the request)
        $currentLogos = (array) $billingSetting->voucher_logos;
        $removedLogos = array_values(array_intersect($currentLogos, (array) $request->input('remove_voucher_logos', [])));
        $newLogos     = array_values(array_diff($currentLogos, $removedLogos));
        foreach ((array) $request->file('voucher_logos', []) as $file) {
            $newLogos[] = $images->upload($file, 'billing', 400, 160, 85);
        }
        $billingSetting->voucher_logos = $newLogos ?: null;

        foreach ($secrets as $field => $value) {
            $billingSetting->replaceCredential($field, $value);
        }
        // T349: late fee amount / from-month badla to unpaid vouchers ka stored late fee + after-due total naye setting se refresh hota hai
        $lateChanged = $billingSetting->isDirty(['late_fee_amount', 'fees_from_month']);
        // 1Bill switched on or biller code changed: unpaid vouchers get the new 1Bill number
        $onebillChanged = $billingSetting->isDirty(['onebill_enabled', 'onebill_biller_code']);

        // $billingSetting->save();
        DB::transaction(function () use ($billingSetting, $lateChanged, $onebillChanged, $vouchers) {
            $billingSetting->save();

            // onebillSetting() also uses the current academic year's setting only
            if ($onebillChanged && AcademicYear::where('id', $billingSetting->academic_year_id)->where('is_current', 1)->exists()) {
                $vouchers->refreshOneBillNumbers();
            }

            // lateFeeSetting() sirf current academic year ki setting use karta hai
            if ($lateChanged && AcademicYear::where('id', $billingSetting->academic_year_id)->where('is_current', 1)->exists()) {
                $vouchers->refreshUnpaid(FeeVoucher::where('status', 'unpaid')->distinct()->pluck('student_id')->all());
            }
        });

        // Removed logo files: delete only when no other year row still lists the file
        foreach ($removedLogos as $logo) {
            $stillUsed = BillingSetting::where('id', '!=', $billingSetting->id)->where('voucher_logos', 'like', '%' . $logo . '%')->exists();
            if (!$stillUsed) {
                $images->delete($logo, 'billing');
            }
        }

        return redirect()->route('billing_settings.index', ['academic_year_id' => $billingSetting->academic_year_id])
            ->with('success', 'Billing settings saved successfully.');
    }

    /**
     * Generate Now: ek type (fees / salary) ka ek mahina
     */
    public function generateNow(Request $request)
    {
        $request->validate([
            'academic_year_id' => 'required|exists:academic_years,id',
            'type'             => 'required|in:fees,salary',
            'month'            => 'required|date_format:Y-m',
            'school_class_id'  => 'nullable|exists:school_class,id', // fees only: empty = all classes
        ], [
            'academic_year_id.required' => 'The Academic Year field is required.',
            'type.required'             => 'The Type field is required.',
            'month.required'            => 'The Month field is required.',
            'month.date_format'         => 'The Month field must be a valid month.',
            'school_class_id.exists'    => 'The selected Class is invalid.',
        ]);

        $billingSetting = BillingSetting::with('academicYear')->where('academic_year_id', $request->academic_year_id)->first();
        if (!$billingSetting) {
            return response()->json(['message' => 'Save the billing settings for this academic year first.'], 422);
        }

        $yearMonths = $request->type === 'fees' ? $this->billing->feeMonths($billingSetting->academicYear) : $this->billing->billingMonths($billingSetting->academicYear);
        if (!in_array($request->month, $yearMonths, true)) {
            return response()->json(['message' => 'This month is outside the selected academic year.'], 422);
        }

        if ($request->type === 'salary' && $request->month >= now()->format('Y-m')) {
            return response()->json([
                'message' => 'Salary slips can only be generated for a completed month (before ' . now()->format('M Y') . ').',
            ], 422);
        }

        // Class select sirf student fees ke liye (salary par ignore)
        $classId = $request->type === 'fees' && $request->filled('school_class_id') ? (int) $request->school_class_id : null;

        $row = $this->billing->runMonth($billingSetting, $request->type, $request->month, $classId);

        return response()->json(['message' => $this->resultMessage([$row])]);
    }

    /**
     * Catch up: from-month se ab tak ke due mahine (ek type)
     */
    public function catchUp(Request $request)
    {
        $request->validate([
            'academic_year_id' => 'required|exists:academic_years,id',
            'type'             => 'required|in:fees,salary',
        ], [
            'academic_year_id.required' => 'The Academic Year field is required.',
            'type.required'             => 'The Type field is required.',
        ]);

        $billingSetting = BillingSetting::with('academicYear')->where('academic_year_id', $request->academic_year_id)->first();
        if (!$billingSetting) {
            return response()->json(['message' => 'Save the billing settings for this academic year first.'], 422);
        }

        $fromMonth = $request->type === 'fees' ? $billingSetting->fees_from_month : $billingSetting->salary_from_month;
        if (!$fromMonth) {
            return response()->json(['message' => 'Set the From Month first (turn the auto switch on and save).'], 422);
        }

        $rows = $this->billing->catchUp($billingSetting, $request->type);
        if (!$rows) {
            return response()->json(['message' => 'Nothing due: no month is waiting to be generated.']);
        }

        return response()->json(['message' => $this->resultMessage($rows)]);
    }

    /**
     * Unmarked staff attendance days of a month (Generate Now salary warning, JSON)
     */
    public function unmarkedDays(Request $request)
    {
        $request->validate(['month' => 'required|date_format:Y-m'], [
            'month.required'    => 'The Month field is required.',
            'month.date_format' => 'The Month field must be a valid month.',
        ]);

        if ($request->month >= now()->format('Y-m')) {
            return response()->json([
                'message' => 'Salary slips can only be generated for a completed month (before ' . now()->format('M Y') . ').',
            ], 422);
        }

        $summary = $this->salary->unmarkedSummary($request->month);

        return response()->json([
            'label'    => Carbon::parse($request->month . '-01')->format('F'),
            'days'     => $summary['days'],
            'headline' => $summary['headline'],
            'dates'    => $summary['dates'],
        ]);
    }

    private function resultMessage(array $rows): string
    {
        $created = array_sum(array_column($rows, 'created'));
        $skipped = array_sum(array_column($rows, 'skipped'));
        $noun    = $rows[0]['type'] === 'fees' ? 'fee row' : 'salary slip';
        $period  = count($rows) === 1
            ? Carbon::parse($rows[0]['month'] . '-01')->format('F Y')
            : count($rows) . ' months';

        $message = $created . ' ' . $noun . ($created === 1 ? '' : 's') . ' created, ' . $skipped . ' skipped (' . $period . ').';

        if ($rows[0]['type'] === 'fees') {
            $vouchers = array_sum(array_column($rows, 'vouchers'));
            $failed   = array_sum(array_column($rows, 'voucher_failed'));
            $vNotes   = array_values(array_filter(array_column($rows, 'voucher_note')));

            if (count($rows) === 1 && $vNotes) {
                $message .= ' ' . $vNotes[0];
            } else {
                $refreshed   = array_sum(array_column($rows, 'vouchers_refreshed'));
                $reactivated = array_sum(array_column($rows, 'vouchers_reactivated'));

                $message .= ' ' . $vouchers . ' voucher' . ($vouchers === 1 ? '' : 's') . ' created';
                $message .= ', ' . $refreshed . ' refreshed, ' . $reactivated . ' reactivated';
                $message .= $failed > 0 ? ', ' . $failed . ' failed (see log).' : '.';
            }
        }

        // Dates kabhi toastr mein nahi: sirf ek chhoti line (full list log mein)
        $notes = array_values(array_filter(array_column($rows, 'note')));
        if (count($notes) === 1 && count($rows) === 1) {
            $message .= ' ' . $notes[0];
        } elseif ($notes) {
            $message .= ' Attendance not marked in ' . count($notes) . ' month(s).';
        }

        return $message;
    }
}
