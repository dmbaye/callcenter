<?php

namespace App\Http\Requests\Onboarding;

use Illuminate\Foundation\Http\FormRequest;

class CompleteOnboardingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'skipped' => ['sometimes', 'boolean'],
            'next' => ['nullable', 'string', 'in:extensions,queues,numbers,members'],
        ];
    }
}
