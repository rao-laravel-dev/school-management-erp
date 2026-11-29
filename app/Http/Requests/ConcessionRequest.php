<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Concessions report filters: page, DataTables source and print use the same rules
class ConcessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route group already has can:access-concessions
    }

    public function rules(): array
    {
        return [
            'academic_year_id'   => 'nullable|integer|exists:academic_years,id',
            'class_id'           => 'nullable|integer|exists:school_class,id',
            'section_id'         => 'nullable|integer|exists:sections,id',
            'discount_policy_id' => 'nullable|integer|exists:discount_policies,id',
            'ids'                => ['nullable', 'string', 'max:3000', 'regex:/^\d+(,\d+)*$/'], // print only: ticked student ids (1,2,3)
        ];
    }
}
