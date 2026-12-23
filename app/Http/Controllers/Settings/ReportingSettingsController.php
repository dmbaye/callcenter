<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateReportingSettingsRequest;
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

    public function update(UpdateReportingSettingsRequest $request): RedirectResponse
    {
        $team = $this->team($request);
        $team->forceFill(['reporting_settings' => ReportingSettings::merge($team, $request->validated())])->save();

        return back()->with('success', __('Reporting settings saved.'));
    }

    private function team(Request $request): Team
    {
        $team = $request->attributes->get('team') ?? $request->user()?->currentTeam;

        abort_unless($team instanceof Team, 404);

        return $team;
    }
}
