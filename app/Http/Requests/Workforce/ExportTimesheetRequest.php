<?php

namespace App\Http\Requests\Workforce;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExportTimesheetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'week' => ['required', 'date_format:Y-m-d'],
            'format' => ['required', Rule::in(['csv', 'xlsx', 'print'])],
            'user' => ['nullable', 'integer'],
        ];
    }
}
