<?php

namespace App\Http\Requests\Workforce;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWorkforceRulesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'max_consecutive_hours' => ['required', 'integer', 'min:1', 'max:24'],
            'min_rest_hours' => ['required', 'integer', 'min:0', 'max:48'],
            'min_rest_after_long_hours' => ['required', 'integer', 'min:0', 'max:72'],
            'max_weekly_hours' => ['required', 'integer', 'min:0', 'max:100'],
            'enforcement' => ['required', Rule::in(['block', 'warn'])],
            'late_tolerance_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'auto_approve_swaps' => ['boolean'],
        ];
    }
}
