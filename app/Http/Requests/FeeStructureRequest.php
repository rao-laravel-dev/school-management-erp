<?php

namespace App\Http\Requests;

use App\Models\FeeType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Fee Structure store + update (AJAX): same rules as before + one structure per class + academic year + fee type
class FeeStructureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Route middleware (can:manage-fee-structures) permission already check kar raha hai
    }

    public function rules(): array
    {
        return [
            'fee_type_id' => [
                'required',
                'exists:fee_types,id',
                // Duplicate: wohi class + academic year + fee type (update par apni row ignore). Class / year khali = whereNull
                Rule::unique('fee_structures', 'fee_type_id')
                    ->where(fn($q) => $q->where('school_class_id', $this->input('school_class_id') ?: null)
                        ->where('academic_year_id', $this->input('academic_year_id') ?: null))
                    ->ignore($this->route('id')),
            ],
            'school_class_id'  => 'nullable|exists:school_class,id',
            'academic_year_id' => 'nullable|exists:academic_years,id',
            'amount'           => 'required|numeric|min:0',
            'due_date'         => 'required|date',
        ];
    }

    public function messages(): array
    {
        $typeName = FeeType::where('id', $this->input('fee_type_id'))->value('name') ?: 'this fee type';

        return [
            'fee_type_id.unique' => "This class already has a {$typeName} structure for this academic year. Edit the existing one instead.",
        ];
    }
}
