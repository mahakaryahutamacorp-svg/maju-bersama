<?php

namespace App\Http\Requests\Tax;

use App\Models\TaxPeriod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTaxPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && ! $this->user()->isCashier();
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'period_mode' => ['required', Rule::in(['month', 'custom'])],
            'month' => ['nullable', 'integer', 'between:1,12', 'required_if:period_mode,month'],
            'year' => ['nullable', 'integer', 'between:2020,2100', 'required_if:period_mode,month'],
            'start_date' => ['nullable', 'date', 'required_if:period_mode,custom'],
            'end_date' => ['nullable', 'date', 'required_if:period_mode,custom', 'after_or_equal:start_date'],
            'scheme' => ['required', Rule::in([TaxPeriod::SCHEME_UMKM, TaxPeriod::SCHEME_BOOKS, TaxPeriod::SCHEME_CUSTOM])],
            'base_mode' => ['nullable', Rule::in([TaxPeriod::BASE_TURNOVER, TaxPeriod::BASE_DPP])],
            'pph_rate' => ['nullable', 'numeric', 'between:0,100'],
            'ppn_rate' => ['nullable', 'numeric', 'between:0,100'],
            'ppn_mode' => ['nullable', Rule::in([TaxPeriod::PPN_NONE, TaxPeriod::PPN_STORED, TaxPeriod::PPN_RECALCULATED])],
        ];
    }
}
