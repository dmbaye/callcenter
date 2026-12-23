<?php

namespace App\Http\Requests\Reports;

use Illuminate\Foundation\Http\FormRequest;

class StoreSavedReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'report_type' => ['required', 'string', 'max:40'],
            'filters' => ['nullable', 'array'],
            'dimensions' => ['nullable', 'array'],
            'is_shared' => ['nullable', 'boolean'],
        ];
    }
}
