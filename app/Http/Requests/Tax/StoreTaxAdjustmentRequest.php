<?php

namespace App\Http\Requests\Tax;

use App\Models\TaxAdjustment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTaxAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && ! $this->user()->isCashier();
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'direction' => ['required', Rule::in([TaxAdjustment::INCREASE, TaxAdjustment::DECREASE])],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'effect' => ['required', Rule::in([
                TaxAdjustment::EFFECT_TURNOVER,
                TaxAdjustment::EFFECT_DPP,
                TaxAdjustment::EFFECT_PPN,
            ])],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
