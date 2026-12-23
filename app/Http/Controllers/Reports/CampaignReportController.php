<?php

namespace App\Http\Controllers\Reports;

use App\Http\Requests\Reports\DateRangeReportFilterRequest;
use App\Models\Campaign;
use App\Models\SavedReport;
use App\Models\Team;
use App\Services\Reporting\CampaignReportService;
use App\Services\Reporting\ReportingSettings;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CampaignReportController extends ReportsBaseController
{
    public function index(DateRangeReportFilterRequest $request, Team $currentTeam, CampaignReportService $reports): Response
    {
        $this->authorizeReports($request, $currentTeam);
        $filters = $request->filters();
        $report = $reports->overview($currentTeam, $filters);
        $report['byCampaignTable'] = $this->paginateRows($report['byCampaign'] ?? [], $request);

        return Inertia::render('reports/Campaigns', [
            'filters' => $filters,
            'savedReports' => SavedReport::query()->where('team_id', $currentTeam->id)->where('report_type', 'campaigns')->where(fn ($q) => $q->where('is_shared', true)->orWhere('user_id', $request->user()->id))->orderBy('name')->get(['id', 'name', 'filters', 'is_shared']),
            'report' => $report,
            'campaigns' => Campaign::query()->where('team_id', $currentTeam->id)->where('kind', Campaign::KIND_OUTBOUND)->orderBy('name')->get(['id', 'name'])->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values()->all(),
            'dashboardKpis' => ReportingSettings::dashboardKpis($currentTeam),
            'canExport' => $this->canExport($request, $currentTeam),
        ]);
    }

    public function export(DateRangeReportFilterRequest $request, Team $currentTeam, CampaignReportService $reports): StreamedResponse
    {
        $this->authorizeReports($request, $currentTeam);
        abort_unless($this->canExport($request, $currentTeam), 403);
        $report = $reports->overview($currentTeam, $request->filters());

        return response()->streamDownload(function () use ($report): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['campaign', 'attempts', 'unique_contacts_attempted', 'reached', 'unique_reached', 'contact_rate', 'callbacks', 'conversions', 'completion_rate']);
            foreach (($report['byCampaign'] ?? []) as $row) {
                fputcsv($out, [$row['name'], $row['attempts'], $row['unique_contacts_attempted'], $row['reached'], $row['unique_reached'], $row['contact_rate'], $row['callbacks'], $row['conversions'], $row['completion_rate']]);
            }
            fclose($out);
        }, 'campaign-report-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
