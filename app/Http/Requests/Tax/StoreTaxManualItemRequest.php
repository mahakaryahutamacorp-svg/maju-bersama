<?php

namespace App\Http\Requests\Tax;

use App\Models\TaxPeriodItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTaxManualItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && ! $this->user()->isCashier();
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'line_role' => ['required', Rule::in([TaxPeriodItem::ROLE_INCOME, TaxPeriodItem::ROLE_RETURN])],
            'document_number' => ['nullable', 'string', 'max:100'],
            'document_date' => ['required', 'date'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'gross' => ['required', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'net' => ['required', 'numeric', 'min:0'],
            'dpp' => ['nullable', 'numeric', 'min:0'],
            'tax' => ['nullable', 'numeric', 'min:0'],
            'exempt' => ['nullable', 'numeric', 'min:0'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
