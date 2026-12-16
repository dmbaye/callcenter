<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Services\Reporting\ReportingSettings;
use Illuminate\Http\Request;

abstract class ReportsBaseController extends Controller
{
    protected function authorizeReports(Request $request, Team $team, string $key = 'view_reports'): void
    {
        $role = $request->user()?->teamRole($team);
        $roleName = $role?->value ?? (is_string($role) ? $role : null);

        if ($roleName === null) {
            $membership = $request->user()?->teams()->where('teams.id', $team->id)->first();
            $pivotRole = $membership?->pivot?->role;
            $roleName = is_string($pivotRole) ? $pivotRole : null;
        }

        abort_unless(ReportingSettings::allows($team, $roleName, $key), 403);
    }

    protected function canExport(Request $request, Team $team): bool
    {
        $role = $request->user()?->teamRole($team);
        $roleName = $role?->value ?? null;
        if ($roleName === null) {
            $membership = $request->user()?->teams()->where('teams.id', $team->id)->first();
            $pivotRole = $membership?->pivot?->role;
            $roleName = is_string($pivotRole) ? $pivotRole : null;
        }

        return ReportingSettings::allows($team, $roleName, 'export_reports');
    }

    /**
     * @param  list<array<string,mixed>>  $rows
     * @return array{data:list<array<string,mixed>>,total:int,per_page:int,current_page:int,last_page:int}
     */
    protected function paginateRows(array $rows, Request $request, int $defaultPerPage = 25): array
    {
        $page = max(1, (int) $request->integer('page', 1));
        $perPage = (int) $request->integer('per_page', $defaultPerPage);
        $perPage = in_array($perPage, [10, 25, 50, 100], true) ? $perPage : $defaultPerPage;
        $total = count($rows);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);
        $data = array_slice($rows, ($page - 1) * $perPage, $perPage);

        return [
            'data' => array_values($data),
            'total' => $total,
            'per_page' => $perPage,
            'current_page' => $page,
            'last_page' => $lastPage,
        ];
    }
}
