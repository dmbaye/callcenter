<?php

namespace App\Http\Controllers\Reports;

use App\Models\Campaign;
use App\Models\SavedReport;
use App\Models\Team;
use App\Services\Reporting\CampaignReportService;
use App\Services\Reporting\ReportingSettings;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CampaignReportController extends ReportsBaseController
{
    public function index(Request $request, Team $currentTeam, CampaignReportService $reports): Response
    {
        $this->authorizeReports($request, $currentTeam);
        $filters = $this->filters($request);
        $report = $reports->overview($currentTeam, $filters);
        $report['byCampaignTable'] = $this->paginateRows($report['byCampaign'] ?? [], $request);

        $campaigns = Campaign::query()
            ->where('team_id', $currentTeam->id)
            ->where('kind', Campaign::KIND_OUTBOUND)
            ->orderBy('name')
            ->get(['id', 'name']);

        $savedReports = SavedReport::query()
            ->where('team_id', $currentTeam->id)
            ->where('report_type', 'campaigns')
            ->where(fn ($q) => $q->where('is_shared', true)->orWhere('user_id', $request->user()->id))
            ->orderBy('name')
            ->get(['id', 'name', 'filters', 'is_shared']);

        return Inertia::render('reports/Campaigns', [
            'filters' => $filters,
            'savedReports' => $savedReports,
            'report' => $report,
            'campaigns' => $campaigns->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values()->all(),
            'dashboardKpis' => ReportingSettings::dashboardKpis($currentTeam),
            'canExport' => $this->canExport($request, $currentTeam),
        ]);
    }

    /**
     * @return array<string,mixed>
     */
    public function export(Request $request, Team $currentTeam, CampaignReportService $reports): StreamedResponse
    {
        $this->authorizeReports($request, $currentTeam);
        abort_unless($this->canExport($request, $currentTeam), 403);
        $report = $reports->overview($currentTeam, $this->filters($request));
        $filename = 'campaign-report-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($report): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['campaign', 'attempts', 'unique_contacts_attempted', 'reached', 'unique_reached', 'contact_rate', 'callbacks', 'conversions', 'completion_rate']);
            foreach (($report['byCampaign'] ?? []) as $row) {
                fputcsv($out, [$row['name'], $row['attempts'], $row['unique_contacts_attempted'], $row['reached'], $row['unique_reached'], $row['contact_rate'], $row['callbacks'], $row['conversions'], $row['completion_rate']]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'campaign' => ['nullable', 'string', 'max:20'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50,100'],
        ]);

        return [
            'from' => $validated['from'] ?? now()->subDays(6)->toDateString(),
            'to' => $validated['to'] ?? now()->toDateString(),
            'campaign' => $validated['campaign'] ?? 'all',
            'page' => (int) ($validated['page'] ?? 1),
            'per_page' => (int) ($validated['per_page'] ?? 25),
        ];
    }
}
