<?php

namespace App\Http\Requests\Tax;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTaxPeriodItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && ! $this->user()->isCashier();
    }

    public function rules(): array
    {
        return [
            'adjusted_gross' => ['required', 'numeric', 'min:0'],
            'adjusted_discount' => ['required', 'numeric', 'min:0'],
            'adjusted_net' => ['required', 'numeric', 'min:0'],
            'adjusted_dpp' => ['required', 'numeric', 'min:0'],
            'adjusted_tax' => ['required', 'numeric', 'min:0'],
            'adjusted_exempt' => ['nullable', 'numeric', 'min:0'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
