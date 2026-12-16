<?php

namespace App\Http\Controllers\Reports;

use App\Models\ReportSchedule;
use App\Models\SavedReport;
use App\Models\Team;
use App\Services\Reporting\ReportingSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportScheduleController extends ReportsBaseController
{
    public function index(Request $request, Team $currentTeam): Response
    {
        $this->authorizeReports($request, $currentTeam);

        return Inertia::render('reports/Schedules', [
            'schedules' => ReportSchedule::query()
                ->where('team_id', $currentTeam->id)
                ->with('savedReport:id,name,report_type')
                ->orderByDesc('id')
                ->get()
                ->map(fn (ReportSchedule $s) => [
                    'id' => $s->id,
                    'saved_report_id' => $s->saved_report_id,
                    'report_name' => $s->savedReport?->name,
                    'report_type' => $s->savedReport?->report_type,
                    'recipients' => $s->recipients ?? [],
                    'frequency' => $s->frequency,
                    'format' => $s->format,
                    'active' => (bool) $s->active,
                    'last_sent_at' => $s->last_sent_at?->toDateTimeString(),
                ])->values()->all(),
            'savedReports' => SavedReport::query()
                ->where('team_id', $currentTeam->id)
                ->where(fn ($q) => $q->where('is_shared', true)->orWhere('user_id', $request->user()->id))
                ->orderBy('name')
                ->get(['id', 'name', 'report_type']),
            'dashboardKpis' => ReportingSettings::dashboardKpis($currentTeam),
            'canExport' => $this->canExport($request, $currentTeam),
        ]);
    }

    public function store(Request $request, Team $currentTeam): RedirectResponse
    {
        $this->authorizeReports($request, $currentTeam);
        $data = $request->validate([
            'saved_report_id' => ['required', 'integer', 'exists:saved_reports,id'],
            'recipients' => ['required', 'string', 'max:1000'],
            'frequency' => ['required', 'in:daily,weekly,monthly'],
            'format' => ['required', 'in:csv'],
            'active' => ['nullable', 'boolean'],
        ]);

        $report = SavedReport::query()->where('team_id', $currentTeam->id)->findOrFail($data['saved_report_id']);
        $emails = collect(preg_split('/[\s,;]+/', $data['recipients']) ?: [])
            ->filter(fn ($e) => is_string($e) && filter_var($e, FILTER_VALIDATE_EMAIL))
            ->values()->all();
        abort_if($emails === [], 422, 'No valid recipients.');

        ReportSchedule::query()->create([
            'team_id' => $currentTeam->id,
            'saved_report_id' => $report->id,
            'created_by' => $request->user()->id,
            'recipients' => $emails,
            'frequency' => $data['frequency'],
            'format' => $data['format'],
            'active' => (bool) ($data['active'] ?? true),
        ]);

        return back()->with('success', __('Schedule saved.'));
    }

    public function update(Request $request, Team $currentTeam, ReportSchedule $schedule): RedirectResponse
    {
        $this->authorizeReports($request, $currentTeam);
        abort_unless($schedule->team_id === $currentTeam->id, 404);

        $data = $request->validate([
            'recipients' => ['required', 'string', 'max:1000'],
            'frequency' => ['required', 'in:daily,weekly,monthly'],
            'active' => ['nullable', 'boolean'],
        ]);
        $emails = collect(preg_split('/[\s,;]+/', $data['recipients']) ?: [])
            ->filter(fn ($e) => is_string($e) && filter_var($e, FILTER_VALIDATE_EMAIL))
            ->values()->all();
        abort_if($emails === [], 422, 'No valid recipients.');

        $schedule->update([
            'recipients' => $emails,
            'frequency' => $data['frequency'],
            'active' => (bool) ($data['active'] ?? false),
        ]);

        return back()->with('success', __('Schedule updated.'));
    }

    public function destroy(Request $request, Team $currentTeam, ReportSchedule $schedule): RedirectResponse
    {
        $this->authorizeReports($request, $currentTeam);
        abort_unless($schedule->team_id === $currentTeam->id, 404);
        $schedule->delete();

        return back()->with('success', __('Schedule deleted.'));
    }
}
