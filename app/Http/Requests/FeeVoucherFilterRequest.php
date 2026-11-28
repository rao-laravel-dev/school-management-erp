<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Fee Vouchers list filters: page and "Print these" use the same rules
class FeeVoucherFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route group already has can:access-fee-vouchers (print routes also can:manage-fee-vouchers)
    }

    public function rules(): array
    {
        return [
            'academic_year_id' => 'nullable|integer|exists:academic_years,id',
            'month'            => 'nullable|date_format:Y-m',
            'class_id'         => 'nullable|integer|exists:school_class,id',
            'section_id'       => 'nullable|integer|exists:sections,id',
            'status'           => 'nullable|in:unpaid,paid,cancelled,all',
            // old: 'search' => 'nullable|string|max:100' (own text box) and 'per_page' (own select): DataTables search box + length menu replace them
            'q'                => 'nullable|string|max:100',      // print_list: DataTables search box text
            'part'             => 'nullable|integer|min:1',
            // DataTables server-side parameters (data route)
            'draw'             => 'nullable|integer',
            'start'            => 'nullable|integer|min:0',
            'length'           => 'nullable|integer|min:-1|max:200',
            'search'           => 'nullable|array',
            'search.value'     => 'nullable|string|max:100',
            'order'            => 'nullable|array',
            'order.*.column'   => 'nullable|integer|min:0',
            'order.*.dir'      => 'nullable|in:asc,desc',
            'columns'          => 'nullable|array',
            'columns.*.data'   => 'nullable|string|max:50',
            'with_cards'       => 'nullable|boolean',
        ];
    }
}
