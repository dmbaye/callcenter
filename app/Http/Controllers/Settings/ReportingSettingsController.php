<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Services\Reporting\ReportingSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportingSettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        $team = $this->team($request);

        return Inertia::render('settings/Reporting', [
            'settings' => ReportingSettings::forTeam($team),
            'defaults' => config('reporting.defaults'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $team = $this->team($request);

        $validated = $request->validate([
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
        ]);

        $settings = ReportingSettings::forTeam($team);
        $settings['service_level'] = [
            'target_seconds' => (int) $validated['service_level']['target_seconds'],
            'short_abandon_seconds' => (int) $validated['service_level']['short_abandon_seconds'],
            'count_abandoned' => (bool) $validated['service_level']['count_abandoned'],
        ];
        $settings['dashboard_kpis'] = array_values(array_filter($validated['dashboard_kpis'] ?? $settings['dashboard_kpis'] ?? []));
        $settings['outcome_mappings'] = array_filter($validated['outcome_mappings'] ?? $settings['outcome_mappings'] ?? [], fn ($v) => is_string($v) && $v !== '');
        $settings['alerts'] = [
            'abandonment_rate_max' => ($validated['alerts']['abandonment_rate_max'] ?? null) !== null && $validated['alerts']['abandonment_rate_max'] !== '' ? (float) $validated['alerts']['abandonment_rate_max'] : null,
            'service_level_min' => ($validated['alerts']['service_level_min'] ?? null) !== null && $validated['alerts']['service_level_min'] !== '' ? (float) $validated['alerts']['service_level_min'] : null,
            'missed_calls_max' => ($validated['alerts']['missed_calls_max'] ?? null) !== null && $validated['alerts']['missed_calls_max'] !== '' ? (int) $validated['alerts']['missed_calls_max'] : null,
        ];
        if (isset($validated['access']) && is_array($validated['access'])) {
            $settings['access'] = collect($validated['access'])->map(
                fn ($roles) => is_array($roles) ? array_values(array_filter($roles, 'is_string')) : []
            )->all();
        }

        $team->forceFill(['reporting_settings' => $settings])->save();

        return back()->with('success', __('Reporting settings saved.'));
    }

    private function team(Request $request): Team
    {
        $team = $request->attributes->get('team') ?? $request->user()?->currentTeam;

        abort_unless($team instanceof Team, 404);

        return $team;
    }
}
