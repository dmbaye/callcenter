<?php

namespace App\Http\Requests\Reports;

use Illuminate\Foundation\Http\FormRequest;

class DateRangeReportFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'interval' => ['nullable', 'in:hour,day,week,month'],
            'queue' => ['nullable', 'string', 'max:100'],
            'agent' => ['nullable', 'string', 'max:20'],
            'campaign' => ['nullable', 'string', 'max:100'],
            'field' => ['nullable', 'string', 'max:100'],
            'field_id' => ['nullable', 'integer'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50,100'],
        ];
    }

    public function filters(array $defaults = []): array
    {
        $validated = $this->validated();
        $base = [
            'from' => $validated['from'] ?? now()->subDays(6)->toDateString(),
            'to' => $validated['to'] ?? now()->toDateString(),
            'interval' => $validated['interval'] ?? 'day',
            'queue' => $validated['queue'] ?? 'all',
            'agent' => $validated['agent'] ?? 'all',
            'campaign' => $validated['campaign'] ?? 'all',
            'field' => $validated['field'] ?? null,
            'field_id' => isset($validated['field_id']) ? (string) $validated['field_id'] : 'all',
            'page' => (int) ($validated['page'] ?? 1),
            'per_page' => (int) ($validated['per_page'] ?? 25),
        ];

        return array_merge($base, $defaults);
    }
}
