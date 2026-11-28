<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Fee Defaulters report filters (T352): page, print, PDF and Excel all use the same rules
class FeeDefaulterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route group already has can:access-fee-defaulters
    }

    public function rules(): array
    {
        return [
            'academic_year_id' => 'nullable|integer|exists:academic_years,id',
            'class_id'         => 'nullable|integer|exists:school_class,id',
            'section_id'       => 'nullable|integer|exists:sections,id',
            'month'            => 'nullable|date_format:Y-m',
            'status'           => 'nullable|in:active_left,active,left,inactive',
        ];
    }
}
