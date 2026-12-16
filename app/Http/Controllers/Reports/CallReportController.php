<?php

namespace App\Http\Controllers\Reports;

use App\Enums\TeamPermission;
use App\Models\SavedReport;
use App\Models\Team;
use App\Services\CallReportService;
use App\Services\Reporting\ReportingSettings;
use App\Services\TeamAgents;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CallReportController extends ReportsBaseController
{
    public function index(Request $request, Team $currentTeam, CallReportService $reports, TeamAgents $teamAgents): Response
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
            ->where('report_type', 'calls')
            ->where(fn ($q) => $q->where('is_shared', true)->orWhere('user_id', $request->user()->id))
            ->orderBy('name')
            ->get(['id', 'name', 'filters', 'is_shared']);

        return Inertia::render('reports/Calls', [
            'filters' => $filters,
            'report' => $report,
            'agents' => $agents,
            'canViewTeam' => $canViewTeam,
            'savedReports' => $savedReports,
            'dashboardKpis' => ReportingSettings::dashboardKpis($currentTeam),
            'canExport' => $this->canExport($request, $currentTeam),
        ]);
    }

    public function export(Request $request, Team $currentTeam, CallReportService $reports): StreamedResponse
    {
        $this->authorizeReports($request, $currentTeam);
        abort_unless($this->canExport($request, $currentTeam), 403);
        $filters = $this->filters($request);
        [$from, $to] = $reports->range($filters);
        $legs = $reports->legs($currentTeam, $filters, $request->user(), $from, $to);

        $rows = $legs->groupBy('call_id')->map(function ($group) {
            $first = $group->first();
            $answered = $group->contains('answered', true);

            return [
                'started_at' => (string) $first['start'],
                'direction' => (string) $first['direction'],
                'extension' => (string) ($first['extension'] ?? ''),
                'number' => (string) ($first['number'] ?? ''),
                'name' => (string) ($first['name'] ?? ''),
                'answered' => $answered ? 'yes' : 'no',
                'talk_seconds' => (int) $group->where('answered', true)->max('billsec'),
                'wait_seconds' => $group->pluck('answer_seconds')->filter(fn ($v) => $v !== null)->min() ?? '',
            ];
        })->sortByDesc('started_at')->values();

        $filename = 'call-report-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['started_at', 'direction', 'extension', 'number', 'name', 'answered', 'talk_seconds', 'wait_seconds']);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array<string,mixed>
     */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'interval' => ['nullable', 'in:hour,day,week,month'],
            'direction' => ['nullable', 'in:all,inbound,outbound'],
            'status' => ['nullable', 'in:all,answered,missed'],
            'agent' => ['nullable', 'string', 'max:20'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50,100'],
        ]);

        return [
            'from' => $validated['from'] ?? now()->subDays(6)->toDateString(),
            'to' => $validated['to'] ?? now()->toDateString(),
            'interval' => $validated['interval'] ?? 'day',
            'direction' => $validated['direction'] ?? 'all',
            'status' => $validated['status'] ?? 'all',
            'agent' => $validated['agent'] ?? 'all',
            'page' => (int) ($validated['page'] ?? 1),
            'per_page' => (int) ($validated['per_page'] ?? 25),
        ];
    }
}
