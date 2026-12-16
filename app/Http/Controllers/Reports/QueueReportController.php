<?php

namespace App\Http\Controllers\Reports;

use App\Models\SavedReport;
use App\Models\Team;
use App\Services\Reporting\QueueReportService;
use App\Services\Reporting\ReportingSettings;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QueueReportController extends ReportsBaseController
{
    public function index(Request $request, Team $currentTeam, QueueReportService $reports): Response
    {
        $this->authorizeReports($request, $currentTeam);
        $filters = $this->filters($request);
        $report = $reports->overview($currentTeam, $filters);
        $report['byQueueTable'] = $this->paginateRows($report['byQueue'] ?? [], $request);

        $queues = $currentTeam->callQueues()->orderBy('name')->get(['id', 'name', 'asterisk_name']);

        $savedReports = SavedReport::query()
            ->where('team_id', $currentTeam->id)
            ->where('report_type', 'queues')
            ->where(fn ($q) => $q->where('is_shared', true)->orWhere('user_id', $request->user()->id))
            ->orderBy('name')
            ->get(['id', 'name', 'filters', 'is_shared']);

        return Inertia::render('reports/Queues', [
            'filters' => $filters,
            'savedReports' => $savedReports,
            'report' => $report,
            'queues' => $queues->map(fn ($q) => ['name' => $q->name, 'asterisk_name' => $q->asterisk_name])->values()->all(),
            'dashboardKpis' => ReportingSettings::dashboardKpis($currentTeam),
            'canExport' => $this->canExport($request, $currentTeam),
        ]);
    }

    /**
     * @return array<string,mixed>
     */
    public function export(Request $request, Team $currentTeam, QueueReportService $reports): StreamedResponse
    {
        $this->authorizeReports($request, $currentTeam);
        abort_unless($this->canExport($request, $currentTeam), 403);
        $report = $reports->overview($currentTeam, $this->filters($request));
        $filename = 'queue-report-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($report): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['queue', 'entered', 'connected', 'abandoned', 'short_abandons', 'timeouts', 'avg_wait_seconds', 'max_wait_seconds', 'service_level', 'abandonment_rate']);
            foreach (($report['byQueue'] ?? []) as $row) {
                fputcsv($out, [$row['queue'], $row['entered'], $row['connected'], $row['abandoned'], $row['short_abandons'], $row['timeouts'], $row['avg_wait_seconds'], $row['max_wait_seconds'], $row['service_level'], $row['abandonment_rate']]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'queue' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50,100'],
        ]);

        return [
            'from' => $validated['from'] ?? now()->subDays(6)->toDateString(),
            'to' => $validated['to'] ?? now()->toDateString(),
            'queue' => $validated['queue'] ?? 'all',
            'page' => (int) ($validated['page'] ?? 1),
            'per_page' => (int) ($validated['per_page'] ?? 25),
        ];
    }
}
