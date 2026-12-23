<?php

namespace App\Http\Controllers\Reports;

use App\Http\Requests\Reports\DateRangeReportFilterRequest;
use App\Models\SavedReport;
use App\Models\Team;
use App\Services\Reporting\QueueReportService;
use App\Services\Reporting\ReportingSettings;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QueueReportController extends ReportsBaseController
{
    public function index(DateRangeReportFilterRequest $request, Team $currentTeam, QueueReportService $reports): Response
    {
        $this->authorizeReports($request, $currentTeam);
        $filters = $request->filters();
        $report = $reports->overview($currentTeam, $filters);
        $report['byQueueTable'] = $this->paginateRows($report['byQueue'] ?? [], $request);

        return Inertia::render('reports/Queues', [
            'filters' => $filters,
            'savedReports' => SavedReport::query()
                ->where('team_id', $currentTeam->id)
                ->where('report_type', 'queues')
                ->where(fn ($q) => $q->where('is_shared', true)->orWhere('user_id', $request->user()->id))
                ->orderBy('name')
                ->get(['id', 'name', 'filters', 'is_shared']),
            'report' => $report,
            'queues' => $currentTeam->callQueues()->orderBy('name')->get(['id', 'name', 'asterisk_name'])->map(fn ($q) => ['name' => $q->name, 'asterisk_name' => $q->asterisk_name])->values()->all(),
            'dashboardKpis' => ReportingSettings::dashboardKpis($currentTeam),
            'canExport' => $this->canExport($request, $currentTeam),
        ]);
    }

    public function export(DateRangeReportFilterRequest $request, Team $currentTeam, QueueReportService $reports): StreamedResponse
    {
        $this->authorizeReports($request, $currentTeam);
        abort_unless($this->canExport($request, $currentTeam), 403);

        $report = $reports->overview($currentTeam, $request->filters());

        return response()->streamDownload(function () use ($report): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['queue', 'entered', 'connected', 'abandoned', 'short_abandons', 'timeouts', 'avg_wait_seconds', 'max_wait_seconds', 'service_level', 'abandonment_rate']);
            foreach (($report['byQueue'] ?? []) as $row) {
                fputcsv($out, [$row['queue'], $row['entered'], $row['connected'], $row['abandoned'], $row['short_abandons'], $row['timeouts'], $row['avg_wait_seconds'], $row['max_wait_seconds'], $row['service_level'], $row['abandonment_rate']]);
            }
            fclose($out);
        }, 'queue-report-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
