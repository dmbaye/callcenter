<?php

namespace App\Http\Controllers\Reports;

use App\Models\SavedReport;
use App\Models\Team;
use App\Services\Reporting\AdvancedReportService;
use App\Services\Reporting\ReportingSettings;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdvancedReportController extends ReportsBaseController
{
    public function index(Request $request, Team $currentTeam, AdvancedReportService $reports): Response
    {
        $this->authorizeReports($request, $currentTeam);
        $filters = $this->filters($request);
        $report = $reports->overview($currentTeam, $filters);
        $report['repeatContactsTable'] = $this->paginateRows($report['repeatContacts']['top_repeat'] ?? [], $request);

        $savedReports = SavedReport::query()
            ->where('team_id', $currentTeam->id)
            ->where('report_type', 'advanced')
            ->where(fn ($q) => $q->where('is_shared', true)->orWhere('user_id', $request->user()->id))
            ->orderBy('name')
            ->get(['id', 'name', 'filters', 'is_shared']);

        return Inertia::render('reports/Advanced', [
            'filters' => $filters,
            'savedReports' => $savedReports,
            'report' => $report,
            'dashboardKpis' => ReportingSettings::dashboardKpis($currentTeam),
            'canExport' => $this->canExport($request, $currentTeam),
        ]);
    }

    public function export(Request $request, Team $currentTeam, AdvancedReportService $reports): StreamedResponse
    {
        $this->authorizeReports($request, $currentTeam);
        abort_unless($this->canExport($request, $currentTeam), 403);
        $report = $reports->overview($currentTeam, $this->filters($request));
        $filename = 'advanced-report-'.now()->format('Ymd-His').'.csv';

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
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string,mixed>
     */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50,100'],
        ]);

        return [
            'from' => $validated['from'] ?? now()->subDays(29)->toDateString(),
            'to' => $validated['to'] ?? now()->toDateString(),
            'page' => (int) ($validated['page'] ?? 1),
            'per_page' => (int) ($validated['per_page'] ?? 25),
        ];
    }
}
