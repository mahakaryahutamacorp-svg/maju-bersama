<?php

namespace App\Http\Requests\Tax;

use App\Models\TaxPeriod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTaxSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && ! $this->user()->isCashier();
    }

    public function rules(): array
    {
        return [
            'legal_name' => ['required', 'string', 'max:200'],
            'scheme' => ['required', Rule::in([TaxPeriod::SCHEME_UMKM, TaxPeriod::SCHEME_BOOKS, TaxPeriod::SCHEME_CUSTOM])],
            'base_mode' => ['required', Rule::in([TaxPeriod::BASE_TURNOVER, TaxPeriod::BASE_DPP])],
            'pph_rate' => ['required', 'numeric', 'between:0,100'],
            'ppn_rate' => ['required', 'numeric', 'between:0,100'],
            'ppn_mode' => ['required', Rule::in([TaxPeriod::PPN_NONE, TaxPeriod::PPN_STORED, TaxPeriod::PPN_RECALCULATED])],
        ];
    }
}
