<?php

namespace App\Http\Requests\Reports;

use Illuminate\Foundation\Http\FormRequest;

class StoreReportScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'saved_report_id' => ['required', 'integer', 'exists:saved_reports,id'],
            'recipients' => ['required', 'string', 'max:1000'],
            'frequency' => ['required', 'in:daily,weekly,monthly'],
            'format' => ['required', 'in:csv'],
            'active' => ['nullable', 'boolean'],
        ];
    }

    /** @return list<string> */
    public function recipientEmails(): array
    {
        return collect(preg_split('/[\s,;]+/', (string) $this->validated('recipients')) ?: [])
            ->filter(fn ($e) => is_string($e) && filter_var($e, FILTER_VALIDATE_EMAIL))
            ->values()
            ->all();
    }
}
