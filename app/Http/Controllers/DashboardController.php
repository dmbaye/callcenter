<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Services\DashboardService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        Team $currentTeam,
        DashboardService $dashboard,
    ): Response {
        $page = $dashboard->for($request, $request->user(), $currentTeam);

        return Inertia::render($page['component'], $page['props']);
    }
}
