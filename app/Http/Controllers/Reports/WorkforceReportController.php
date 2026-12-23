<?php

namespace App\Http\Controllers\Reports;

use App\Enums\TeamPermission;
use App\Http\Requests\Reports\DateRangeReportFilterRequest;
use App\Models\SavedReport;
use App\Models\Team;
use App\Models\User;
use App\Services\Reporting\ReportingSettings;
use App\Services\Reporting\WorkforceReportService;
use App\Services\TeamAgents;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WorkforceReportController extends ReportsBaseController
{
    public function index(DateRangeReportFilterRequest $request, Team $currentTeam, WorkforceReportService $reports, TeamAgents $teamAgents): Response
    {
        $this->authorizeReports($request, $currentTeam);
        $filters = $request->filters();
        $report = $reports->overview($currentTeam, $filters, $request->user());
        $report['agentsTable'] = $this->paginateRows($report['agents'] ?? [], $request);
        $canViewTeam = $request->user()->hasTeamPermission($currentTeam, TeamPermission::MonitorAgents);

        return Inertia::render('reports/Workforce', [
            'filters' => $filters,
            'savedReports' => SavedReport::query()->where('team_id', $currentTeam->id)->where('report_type', 'workforce')->where(fn ($q) => $q->where('is_shared', true)->orWhere('user_id', $request->user()->id))->orderBy('name')->get(['id', 'name', 'filters', 'is_shared']),
            'report' => $report,
            'agents' => $canViewTeam ? $teamAgents->for($currentTeam)->map(fn (User $member) => ['id' => $member->id, 'name' => $member->name])->values()->all() : [],
            'canViewTeam' => $canViewTeam,
            'dashboardKpis' => ReportingSettings::dashboardKpis($currentTeam),
            'canExport' => $this->canExport($request, $currentTeam),
        ]);
    }

    public function export(DateRangeReportFilterRequest $request, Team $currentTeam, WorkforceReportService $reports): StreamedResponse
    {
        $this->authorizeReports($request, $currentTeam);
        abort_unless($this->canExport($request, $currentTeam), 403);
        $report = $reports->overview($currentTeam, $request->filters(), $request->user());

        return response()->streamDownload(function () use ($report): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['agent', 'scheduled_minutes', 'worked_minutes', 'break_minutes', 'late_count', 'early_departure_count', 'absence_count', 'adherence']);
            foreach (($report['agents'] ?? []) as $row) {
                fputcsv($out, [$row['name'], $row['scheduled_minutes'], $row['worked_minutes'], $row['break_minutes'], $row['late_count'], $row['early_departure_count'], $row['absence_count'], $row['adherence']]);
            }
            fclose($out);
        }, 'workforce-report-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
