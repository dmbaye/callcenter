<?php

namespace App\Http\Controllers\Reports;

use App\Enums\TeamPermission;
use App\Http\Requests\Reports\AgentReportFilterRequest;
use App\Models\SavedReport;
use App\Models\Team;
use App\Services\Reporting\AgentReportService;
use App\Services\Reporting\ReportingSettings;
use App\Services\TeamAgents;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AgentReportController extends ReportsBaseController
{
    public function index(AgentReportFilterRequest $request, Team $currentTeam, AgentReportService $reports, TeamAgents $teamAgents): Response
    {
        $this->authorizeReports($request, $currentTeam);
        $filters = $request->filters();
        $canViewTeam = $request->user()->hasTeamPermission($currentTeam, TeamPermission::MonitorAgents);

        return Inertia::render('reports/Agents', [
            'filters' => $filters,
            'savedReports' => SavedReport::query()
                ->where('team_id', $currentTeam->id)
                ->where('report_type', 'agents')
                ->where(fn ($q) => $q->where('is_shared', true)->orWhere('user_id', $request->user()->id))
                ->orderBy('name')
                ->get(['id', 'name', 'filters', 'is_shared']),
            'report' => $reports->overview($currentTeam, $filters, $request->user()),
            'agents' => $canViewTeam
                ? $teamAgents->for($currentTeam)->map(fn ($member) => [
                    'name' => $member->name,
                    'extension' => $member->phoneExtensionFor($currentTeam)?->extension,
                ])->filter(fn ($a) => ! empty($a['extension']))->values()->all()
                : [],
            'canViewTeam' => $canViewTeam,
            'dashboardKpis' => ReportingSettings::dashboardKpis($currentTeam),
            'canExport' => $this->canExport($request, $currentTeam),
        ]);
    }

    public function export(AgentReportFilterRequest $request, Team $currentTeam, AgentReportService $reports): StreamedResponse
    {
        $this->authorizeReports($request, $currentTeam);
        abort_unless($this->canExport($request, $currentTeam), 403);

        $filters = $request->filters();
        $filters['page'] = 1;
        $filters['per_page'] = 100000;
        $report = $reports->overview($currentTeam, $filters, $request->user());

        return response()->streamDownload(function () use ($report): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['agent', 'extension', 'offered', 'answered', 'missed', 'aht_seconds', 'talk_seconds', 'acw_seconds', 'ready_seconds', 'paused_seconds', 'occupancy']);
            foreach (($report['agents'] ?? []) as $row) {
                fputcsv($out, [$row['name'], $row['extension'], $row['offered'], $row['answered'], $row['missed'], $row['aht_seconds'], $row['talk_seconds'], $row['acw_seconds'], $row['ready_seconds'], $row['paused_seconds'], $row['occupancy']]);
            }
            fclose($out);
        }, 'agent-report-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
