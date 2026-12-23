<?php

namespace App\Http\Controllers\Reports;

use App\Http\Requests\Reports\StoreReportScheduleRequest;
use App\Http\Requests\Reports\UpdateReportScheduleRequest;
use App\Models\ReportSchedule;
use App\Models\Team;
use App\Services\Reporting\ReportingSettings;
use App\Services\Reporting\ReportScheduleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportScheduleController extends ReportsBaseController
{
    public function __construct(private ReportScheduleService $service) {}

    public function index(Request $request, Team $currentTeam): Response
    {
        $this->authorizeReports($request, $currentTeam);

        return Inertia::render('reports/Schedules', [
            'schedules' => $this->service->list($currentTeam),
            'savedReports' => $this->service->savedReports($currentTeam, $request->user()),
            'dashboardKpis' => ReportingSettings::dashboardKpis($currentTeam),
            'canExport' => $this->canExport($request, $currentTeam),
        ]);
    }

    public function store(StoreReportScheduleRequest $request, Team $currentTeam): RedirectResponse
    {
        $this->authorizeReports($request, $currentTeam);
        $emails = $request->recipientEmails();
        abort_if($emails === [], 422, 'No valid recipients.');

        $this->service->create($currentTeam, $request->user(), $request->validated(), $emails);

        return back()->with('success', __('Schedule saved.'));
    }

    public function update(UpdateReportScheduleRequest $request, Team $currentTeam, ReportSchedule $schedule): RedirectResponse
    {
        $this->authorizeReports($request, $currentTeam);
        abort_unless($schedule->team_id === $currentTeam->id, 404);

        $emails = $request->recipientEmails();
        abort_if($emails === [], 422, 'No valid recipients.');

        $this->service->update($schedule, $request->validated(), $emails);

        return back()->with('success', __('Schedule updated.'));
    }

    public function destroy(Request $request, Team $currentTeam, ReportSchedule $schedule): RedirectResponse
    {
        $this->authorizeReports($request, $currentTeam);
        abort_unless($schedule->team_id === $currentTeam->id, 404);
        $schedule->delete();

        return back()->with('success', __('Schedule deleted.'));
    }
}
