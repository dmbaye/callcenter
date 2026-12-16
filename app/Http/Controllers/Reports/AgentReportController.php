<?php

namespace App\Http\Controllers\Reports;

use App\Enums\TeamPermission;
use App\Models\SavedReport;
use App\Models\Team;
use App\Services\Reporting\AgentReportService;
use App\Services\Reporting\ReportingSettings;
use App\Services\TeamAgents;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AgentReportController extends ReportsBaseController
{
    public function index(Request $request, Team $currentTeam, AgentReportService $reports, TeamAgents $teamAgents): Response
    {
        $this->authorizeReports($request, $currentTeam);
        $filters = $this->filters($request);
        $report = $reports->overview($currentTeam, $filters, $request->user());
        $canViewTeam = $request->user()->hasTeamPermission($currentTeam, TeamPermission::MonitorAgents);

        $agents = $canViewTeam
            ? $teamAgents->for($currentTeam)->map(fn ($member) => [
                'name' => $member->name,
                'extension' => $member->phoneExtensionFor($currentTeam)?->extension,
            ])->filter(fn ($a) => ! empty($a['extension']))->values()->all()
            : [];

        $savedReports = SavedReport::query()
            ->where('team_id', $currentTeam->id)
            ->where('report_type', 'agents')
            ->where(fn ($q) => $q->where('is_shared', true)->orWhere('user_id', $request->user()->id))
            ->orderBy('name')
            ->get(['id', 'name', 'filters', 'is_shared']);

        return Inertia::render('reports/Agents', [
            'filters' => $filters,
            'savedReports' => $savedReports,
            'report' => $report,
            'agents' => $agents,
            'canViewTeam' => $canViewTeam,
            'dashboardKpis' => ReportingSettings::dashboardKpis($currentTeam),
            'canExport' => $this->canExport($request, $currentTeam),
        ]);
    }

    /**
     * @return array<string,mixed>
     */
    public function export(Request $request, Team $currentTeam, AgentReportService $reports): StreamedResponse
    {
        $this->authorizeReports($request, $currentTeam);
        abort_unless($this->canExport($request, $currentTeam), 403);
        $filters = $this->filters($request);
        $filters['page'] = 1;
        $filters['per_page'] = 100000;
        $report = $reports->overview($currentTeam, $filters, $request->user());
        $filename = 'agent-report-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($report): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['agent', 'extension', 'offered', 'answered', 'missed', 'aht_seconds', 'talk_seconds', 'acw_seconds', 'ready_seconds', 'paused_seconds', 'occupancy']);
            foreach (($report['agents'] ?? []) as $row) {
                fputcsv($out, [$row['name'], $row['extension'], $row['offered'], $row['answered'], $row['missed'], $row['aht_seconds'], $row['talk_seconds'], $row['acw_seconds'], $row['ready_seconds'], $row['paused_seconds'], $row['occupancy']]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'agent' => ['nullable', 'string', 'max:20'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50,100'],
        ]);

        return [
            'from' => $validated['from'] ?? now()->subDays(6)->toDateString(),
            'to' => $validated['to'] ?? now()->toDateString(),
            'agent' => $validated['agent'] ?? 'all',
            'page' => (int) ($validated['page'] ?? 1),
            'per_page' => (int) ($validated['per_page'] ?? 25),
        ];
    }
}
