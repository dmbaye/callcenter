<?php

namespace App\Http\Controllers\Reports;

use App\Enums\TeamPermission;
use App\Http\Requests\Reports\CallReportFilterRequest;
use App\Models\SavedReport;
use App\Models\Team;
use App\Services\Reporting\CallReportService;
use App\Services\Reporting\ReportingSettings;
use App\Services\TeamAgents;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CallReportController extends ReportsBaseController
{
    public function index(CallReportFilterRequest $request, Team $currentTeam, CallReportService $reports, TeamAgents $teamAgents): Response
    {
        $this->authorizeReports($request, $currentTeam);
        $filters = $request->filters();
        $canViewTeam = $request->user()->hasTeamPermission($currentTeam, TeamPermission::MonitorAgents);

        return Inertia::render('reports/Calls', [
            'filters' => $filters,
            'report' => $reports->overview($currentTeam, $filters, $request->user()),
            'agents' => $canViewTeam
                ? $teamAgents->for($currentTeam)->map(fn ($member) => [
                    'name' => $member->name,
                    'extension' => $member->phoneExtensionFor($currentTeam)?->extension,
                ])->filter(fn ($a) => ! empty($a['extension']))->values()->all()
                : [],
            'canViewTeam' => $canViewTeam,
            'savedReports' => SavedReport::query()
                ->where('team_id', $currentTeam->id)
                ->where('report_type', 'calls')
                ->where(fn ($q) => $q->where('is_shared', true)->orWhere('user_id', $request->user()->id))
                ->orderBy('name')
                ->get(['id', 'name', 'filters', 'is_shared']),
            'dashboardKpis' => ReportingSettings::dashboardKpis($currentTeam),
            'canExport' => $this->canExport($request, $currentTeam),
        ]);
    }

    public function export(CallReportFilterRequest $request, Team $currentTeam, CallReportService $reports): StreamedResponse
    {
        $this->authorizeReports($request, $currentTeam);
        abort_unless($this->canExport($request, $currentTeam), 403);

        $filters = $request->filters();
        $rows = $reports->exportRows($currentTeam, $filters, $request->user());
        [$from, $to] = $reports->range($filters);
        $filename = 'call-report-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['started_at', 'direction', 'extension', 'number', 'name', 'answered', 'talk_seconds', 'wait_seconds']);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
