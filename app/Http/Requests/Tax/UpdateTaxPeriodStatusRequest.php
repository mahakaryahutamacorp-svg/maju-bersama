<?php

namespace App\Http\Requests\Tax;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTaxPeriodStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && ! $this->user()->isCashier();
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['draft', 'reviewed', 'ready', 'paid', 'reported'])],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'payment_note' => ['nullable', 'string', 'max:2000'],
            'reported_note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
