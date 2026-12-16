<?php

namespace App\Http\Controllers\Reports;

use App\Enums\TeamPermission;
use App\Models\SavedReport;
use App\Models\Team;
use App\Models\User;
use App\Services\Reporting\ReportingSettings;
use App\Services\Reporting\WorkforceReportService;
use App\Services\TeamAgents;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WorkforceReportController extends ReportsBaseController
{
    public function index(Request $request, Team $currentTeam, WorkforceReportService $reports, TeamAgents $teamAgents): Response
    {
        $this->authorizeReports($request, $currentTeam);
        $filters = $this->filters($request);
        $report = $reports->overview($currentTeam, $filters, $request->user());
        $report['agentsTable'] = $this->paginateRows($report['agents'] ?? [], $request);
        $canViewTeam = $request->user()->hasTeamPermission($currentTeam, TeamPermission::MonitorAgents);

        $agents = $canViewTeam
            ? $teamAgents->for($currentTeam)->map(fn (User $member) => ['id' => $member->id, 'name' => $member->name])->values()->all()
            : [];

        $savedReports = SavedReport::query()
            ->where('team_id', $currentTeam->id)
            ->where('report_type', 'workforce')
            ->where(fn ($q) => $q->where('is_shared', true)->orWhere('user_id', $request->user()->id))
            ->orderBy('name')
            ->get(['id', 'name', 'filters', 'is_shared']);

        return Inertia::render('reports/Workforce', [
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
    public function export(Request $request, Team $currentTeam, WorkforceReportService $reports): StreamedResponse
    {
        $this->authorizeReports($request, $currentTeam);
        abort_unless($this->canExport($request, $currentTeam), 403);
        $report = $reports->overview($currentTeam, $this->filters($request), $request->user());
        $filename = 'workforce-report-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($report): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['agent', 'scheduled_minutes', 'worked_minutes', 'break_minutes', 'late_count', 'early_departure_count', 'absence_count', 'adherence']);
            foreach (($report['agents'] ?? []) as $row) {
                fputcsv($out, [$row['name'], $row['scheduled_minutes'], $row['worked_minutes'], $row['break_minutes'], $row['late_count'], $row['early_departure_count'], $row['absence_count'], $row['adherence']]);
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
