<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CallOutcomeFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:50'],
            'outcome' => ['nullable', 'string', 'max:60'],
            'direction' => ['nullable', 'in:inbound,outbound'],
            'per_page' => ['nullable', 'integer', 'in:10,15,25,50'],
            'format' => ['nullable', 'in:csv,xlsx'],
        ];
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        return $this->validated();
    }
}
