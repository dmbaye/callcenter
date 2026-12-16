<?php

namespace App\Http\Controllers\Reports;

use App\Models\SavedReport;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SavedReportController extends ReportsBaseController
{
    public function store(Request $request, Team $currentTeam): RedirectResponse
    {
        $this->authorizeReports($request, $currentTeam);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'report_type' => ['required', 'string', 'max:40'],
            'filters' => ['nullable', 'array'],
            'dimensions' => ['nullable', 'array'],
            'is_shared' => ['nullable', 'boolean'],
        ]);

        SavedReport::query()->create([
            'team_id' => $currentTeam->id,
            'user_id' => $request->user()->id,
            'name' => $data['name'],
            'report_type' => $data['report_type'],
            'filters' => $data['filters'] ?? [],
            'dimensions' => $data['dimensions'] ?? [],
            'is_shared' => (bool) ($data['is_shared'] ?? false),
        ]);

        return back()->with('success', __('Report saved.'));
    }

    public function destroy(Request $request, Team $currentTeam, SavedReport $savedReport): RedirectResponse
    {
        $this->authorizeReports($request, $currentTeam);
        abort_unless($savedReport->team_id === $currentTeam->id, 404);
        abort_unless($savedReport->user_id === $request->user()->id || (bool) $savedReport->is_shared, 403);

        $savedReport->delete();

        return back()->with('success', __('Report deleted.'));
    }
}
