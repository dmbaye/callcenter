<?php

namespace App\Http\Controllers\Reports;

use App\Http\Requests\Reports\DateRangeReportFilterRequest;
use App\Models\SavedReport;
use App\Models\Team;
use App\Services\Reporting\CrmOutcomeReportService;
use App\Services\Reporting\ReportingSettings;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CrmOutcomeReportController extends ReportsBaseController
{
    public function index(DateRangeReportFilterRequest $request, Team $currentTeam, CrmOutcomeReportService $reports): Response
    {
        $this->authorizeReports($request, $currentTeam);
        $filters = $request->filters();
        if (! $request->filled('from')) {
            $filters['from'] = now()->subDays(29)->toDateString();
        }

        return Inertia::render('reports/CrmOutcomes', [
            'filters' => $filters,
            'savedReports' => SavedReport::query()->where('team_id', $currentTeam->id)->where('report_type', 'crm-outcomes')->where(fn ($q) => $q->where('is_shared', true)->orWhere('user_id', $request->user()->id))->orderBy('name')->get(['id', 'name', 'filters', 'is_shared']),
            'report' => $reports->overview($currentTeam, $filters),
            'dashboardKpis' => ReportingSettings::dashboardKpis($currentTeam),
            'canExport' => $this->canExport($request, $currentTeam),
        ]);
    }

    public function export(DateRangeReportFilterRequest $request, Team $currentTeam, CrmOutcomeReportService $reports): StreamedResponse
    {
        $this->authorizeReports($request, $currentTeam);
        abort_unless($this->canExport($request, $currentTeam), 403);
        $report = $reports->overview($currentTeam, $request->filters());

        return response()->streamDownload(function () use ($report): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['type', 'name', 'count']);
            foreach (($report['outcomes'] ?? []) as $row) {
                fputcsv($out, ['outcome', $row['outcome'], $row['count']]);
            }
            foreach (($report['mappedOutcomes'] ?? []) as $row) {
                fputcsv($out, ['category', $row['category'], $row['count']]);
            }
            foreach (($report['objects'] ?? []) as $row) {
                fputcsv($out, ['object', $row['name'], $row['records_created']]);
            }
            fclose($out);
        }, 'crm-outcomes-report-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
