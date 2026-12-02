<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Http\Requests\FeeStructureRequest;
use App\Models\AcademicYear;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\SchoolClass;
use App\Models\StudentFees;
use App\Services\FeeVoucherService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FeeStructureController extends Controller
{
    public function index()
    {
        $feeStructures = FeeStructure::with(['feeType', 'schoolClass', 'academicYear'])->latest()->get();
        $feeTypes      = FeeType::all();
        $schoolClasses = SchoolClass::all();
        $academicYears = AcademicYear::all();

        return view('admin.fee_structure.index', compact(
            'feeStructures',
            'feeTypes',
            'schoolClasses',
            'academicYears'
        ));
    }

    // Validation (+ duplicate class/year/fee type check) FeeStructureRequest mein
    public function store(FeeStructureRequest $request)
    {
        FeeStructure::create($request->only([
            'fee_type_id',
            'school_class_id',
            'academic_year_id',
            'amount',
            'due_date'
        ]));

        return response()->json(['message' => 'Fee structure added successfully.']);
    }

    public function update(FeeStructureRequest $request, $id)
    {
        $feeStructure = FeeStructure::findOrFail($id);
        $oldAmount    = (float) $feeStructure->amount;

        $feeStructure->update($request->only([
            'fee_type_id',
            'school_class_id',
            'academic_year_id',
            'amount',
            'due_date'
        ]));

        // Amount changed: unpaid rows (paid_amount 0) of the CURRENT month onward can take the new amount (older dues never go up);
        // the page asks "Update N unpaid row(s) from {Month} onward to Rs X?"
        $unpaid = ((float) $feeStructure->amount !== $oldAmount)
            ? $this->syncableRows($feeStructure)->count()
            : 0;

        return response()->json([
            'message'     => 'Fee structure updated successfully.',
            'unpaid_rows' => $unpaid,
            'amount'      => number_format((float) $feeStructure->amount, 2),
            'from_month'  => now()->format('F Y'), // Karachi (app timezone) current month, for the Swal text
            'sync_url'    => $unpaid > 0 ? route('fee_structure.sync', $feeStructure->id) : null,
        ]);
    }

    // Unpaid rows (no payment) of this structure whose month (period, else due_date month) is the current month or later.
    // Older unpaid months keep their old amount.
    private function syncableRows(FeeStructure $feeStructure)
    {
        return $feeStructure->studentFees()
            ->where('status', 'unpaid')
            ->where('paid_amount', 0)
            ->whereRaw("COALESCE(period, DATE_FORMAT(due_date, '%Y-%m')) >= ?", [now()->format('Y-m')]);
    }

    // Sync the UNPAID rows of this structure (current month onward) to the current amount + discounts. Partial / paid / excluded / older rows are never touched.
    public function sync($id)
    {
        $feeStructure = FeeStructure::findOrFail($id);

        $updated = DB::transaction(function () use ($feeStructure) {
            // old: $feeStructure->studentFees()->with(...)->where('status', 'unpaid')->where('paid_amount', 0) (also raised old months)
            $rows = $this->syncableRows($feeStructure)->with('feeType', 'feeStructure')->lockForUpdate()->get();

            $discounts = \App\Models\StudentDiscount::whereIn('student_id', $rows->pluck('student_id')->unique())
                ->where('status', 1)->with('discountPolicy')->get()->groupBy('student_id');

            $billing = app(\App\Services\BillingService::class);
            $changed = 0;
            foreach ($rows as $row) {
                if ($billing->recalcRow($row, $discounts->get($row->student_id, collect()))) {
                    $changed++;
                }
            }

            app(FeeVoucherService::class)->refreshUnpaid($rows->pluck('student_id')->unique()->all());

            return $changed;
        });

        return response()->json(['message' => "{$updated} unpaid fee row(s) updated.", 'updated' => $updated]);
    }

    // Generate button hata diya: fee rows sirf BillingService se bante hain (Billing Settings Generate Now / auto / Approve / Assign Fee)

    // Ungenerate: is structure ki ek mahine ki rows (period, warna due_date ka mahina)
    private function rowsOfMonth(FeeStructure $feeStructure, string $month)
    {
        return StudentFees::where('fee_structure_id', $feeStructure->id)
            ->whereRaw("COALESCE(period, DATE_FORMAT(due_date, '%Y-%m')) = ?", [$month]);
    }

    // Ungenerate preview: kitni rows delete hongi (koi payment nahi) aur kitni skip (payment / late fee hai)
    public function ungeneratePreview(Request $request, $id)
    {
        $request->validate(['month' => 'required|date_format:Y-m'], [
            'month.required'    => 'The Month field is required.',
            'month.date_format' => 'The Month field must be a valid month.',
        ]);

        $feeStructure = FeeStructure::findOrFail($id);

        $total     = $this->rowsOfMonth($feeStructure, $request->month)->count();
        $deletable = $this->rowsOfMonth($feeStructure, $request->month)->deletable()->count();

        return response()->json(['total' => $total, 'deletable' => $deletable, 'skipped' => $total - $deletable]);
    }
    // End Method

    // Ungenerate: payment-free rows delete, unpaid vouchers refresh / cancel. Paid / partial rows kabhi delete nahi hoti.
    public function ungenerate(Request $request, $id)
    {
        $request->validate(['month' => 'required|date_format:Y-m'], [
            'month.required'    => 'The Month field is required.',
            'month.date_format' => 'The Month field must be a valid month.',
        ]);

        $feeStructure = FeeStructure::findOrFail($id);

        $result = DB::transaction(function () use ($feeStructure, $request) {
            $total = $this->rowsOfMonth($feeStructure, $request->month)->count();

            // Lock + dobara check transaction ke andar (koi payment beech mein aa gayi to wo row skip)
            $rows = $this->rowsOfMonth($feeStructure, $request->month)->deletable()->lockForUpdate()->get(['id', 'student_id']);

            StudentFees::whereIn('id', $rows->pluck('id'))->delete();

            if ($rows->isNotEmpty()) {
                app(FeeVoucherService::class)->refreshUnpaid($rows->pluck('student_id')->unique()->all());
            }

            return ['deleted' => $rows->count(), 'skipped' => $total - $rows->count()];
        });

        return response()->json([
            'message' => 'Deleted ' . $result['deleted'] . ' fee row(s), skipped ' . $result['skipped'] . ' (have payments).',
            'deleted' => $result['deleted'],
            'skipped' => $result['skipped'],
        ]);
    }
    // End Method

    public function destroy($id)
    {
        $feeStructure = FeeStructure::findOrFail($id);

        // Generated fee rows hon to delete nahi (FK RESTRICT bhi hai): pehle Ungenerate, paid rows wali structure kabhi delete nahi
        $rows = $feeStructure->studentFees()->count();
        if ($rows > 0) {
            return response()->json([
                'message' => "This fee structure has {$rows} generated fee rows. Ungenerate the unpaid rows first; a structure with paid rows cannot be deleted.",
            ], 422);
        }

        $feeStructure->delete();

        return response()->json(['message' => 'Fee structure deleted successfully.']);
    }
}
