<?php

namespace App\Http\Requests\Tax;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ResolveTaxItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && ! $this->user()->isCashier();
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['accept', 'keep'])],
        ];
    }
}
