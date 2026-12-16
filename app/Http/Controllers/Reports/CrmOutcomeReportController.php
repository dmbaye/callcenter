<?php

namespace App\Http\Controllers\Reports;

use App\Models\SavedReport;
use App\Models\Team;
use App\Services\Reporting\CrmOutcomeReportService;
use App\Services\Reporting\ReportingSettings;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CrmOutcomeReportController extends ReportsBaseController
{
    public function index(Request $request, Team $currentTeam, CrmOutcomeReportService $reports): Response
    {
        $this->authorizeReports($request, $currentTeam);
        $filters = $this->filters($request);

        $savedReports = SavedReport::query()
            ->where('team_id', $currentTeam->id)
            ->where('report_type', 'crm-outcomes')
            ->where(fn ($q) => $q->where('is_shared', true)->orWhere('user_id', $request->user()->id))
            ->orderBy('name')
            ->get(['id', 'name', 'filters', 'is_shared']);

        return Inertia::render('reports/CrmOutcomes', [
            'filters' => $filters,
            'savedReports' => $savedReports,
            'report' => $reports->overview($currentTeam, $filters),
            'dashboardKpis' => ReportingSettings::dashboardKpis($currentTeam),
            'canExport' => $this->canExport($request, $currentTeam),
        ]);
    }

    /**
     * @return array<string,mixed>
     */
    public function export(Request $request, Team $currentTeam, CrmOutcomeReportService $reports): StreamedResponse
    {
        $this->authorizeReports($request, $currentTeam);
        abort_unless($this->canExport($request, $currentTeam), 403);
        $report = $reports->overview($currentTeam, $this->filters($request));
        $filename = 'crm-outcomes-report-'.now()->format('Ymd-His').'.csv';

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
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'field_id' => ['nullable', 'integer'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50,100'],
        ]);

        return [
            'from' => $validated['from'] ?? now()->subDays(29)->toDateString(),
            'to' => $validated['to'] ?? now()->toDateString(),
            'field_id' => isset($validated['field_id']) ? (string) $validated['field_id'] : 'all',
            'page' => (int) ($validated['page'] ?? 1),
            'per_page' => (int) ($validated['per_page'] ?? 25),
        ];
    }
}
