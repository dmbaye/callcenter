<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class UpdateReportingSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'service_level.target_seconds' => ['required', 'integer', 'min:1', 'max:600'],
            'service_level.short_abandon_seconds' => ['required', 'integer', 'min:0', 'max:120'],
            'service_level.count_abandoned' => ['required', 'boolean'],
            'dashboard_kpis' => ['nullable', 'array'],
            'dashboard_kpis.*' => ['string', 'max:64'],
            'outcome_mappings' => ['nullable', 'array'],
            'outcome_mappings.*' => ['nullable', 'string', 'max:64'],
            'alerts.abandonment_rate_max' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'alerts.service_level_min' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'alerts.missed_calls_max' => ['nullable', 'integer', 'min:0'],
            'access' => ['nullable', 'array'],
            'access.view_reports' => ['nullable', 'array'],
            'access.view_team_reports' => ['nullable', 'array'],
            'access.view_personal_reports' => ['nullable', 'array'],
            'access.view_costs' => ['nullable', 'array'],
            'access.view_recordings' => ['nullable', 'array'],
            'access.export_reports' => ['nullable', 'array'],
            'access.*.*' => ['string', 'max:32'],
        ];
    }
}
