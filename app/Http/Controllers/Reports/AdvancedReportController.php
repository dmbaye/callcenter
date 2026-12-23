<?php

namespace App\Http\Controllers\Reports;

use App\Http\Requests\Reports\DateRangeReportFilterRequest;
use App\Models\SavedReport;
use App\Models\Team;
use App\Services\Reporting\AdvancedReportService;
use App\Services\Reporting\ReportingSettings;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdvancedReportController extends ReportsBaseController
{
    public function index(DateRangeReportFilterRequest $request, Team $currentTeam, AdvancedReportService $reports): Response
    {
        $this->authorizeReports($request, $currentTeam);
        $filters = $request->filters();
        if (! $request->filled('from')) {
            $filters['from'] = now()->subDays(29)->toDateString();
        }
        $report = $reports->overview($currentTeam, $filters);
        $report['repeatContactsTable'] = $this->paginateRows($report['repeatContacts']['top_repeat'] ?? [], $request);

        return Inertia::render('reports/Advanced', [
            'filters' => $filters,
            'savedReports' => SavedReport::query()->where('team_id', $currentTeam->id)->where('report_type', 'advanced')->where(fn ($q) => $q->where('is_shared', true)->orWhere('user_id', $request->user()->id))->orderBy('name')->get(['id', 'name', 'filters', 'is_shared']),
            'report' => $report,
            'dashboardKpis' => ReportingSettings::dashboardKpis($currentTeam),
            'canExport' => $this->canExport($request, $currentTeam),
        ]);
    }

    public function export(DateRangeReportFilterRequest $request, Team $currentTeam, AdvancedReportService $reports): StreamedResponse
    {
        $this->authorizeReports($request, $currentTeam);
        abort_unless($this->canExport($request, $currentTeam), 403);
        $report = $reports->overview($currentTeam, $request->filters());

        return response()->streamDownload(function () use ($report): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['section', 'metric', 'value']);
            foreach (['fcr', 'repeatContacts', 'callbackEffectiveness', 'csat', 'funnel', 'costs'] as $section) {
                foreach ((array) ($report[$section] ?? []) as $k => $v) {
                    if (is_array($v)) {
                        $v = json_encode($v);
                    }
                    fputcsv($out, [$section, (string) $k, $v]);
                }
            }
            fclose($out);
        }, 'advanced-report-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
