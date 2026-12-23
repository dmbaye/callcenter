<?php

namespace App\Http\Controllers\Qa;

use App\Enums\TeamPermission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Qa\StoreQaScorecardRequest;
use App\Models\QaScorecard;
use App\Models\Team;
use App\Services\Qa\QaScorecardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class QaScorecardController extends Controller
{
    public function __construct(private QaScorecardService $service) {}

    public function index(Request $request, Team $currentTeam): Response
    {
        Gate::authorize('viewAny', [QaScorecard::class, $currentTeam]);

        return Inertia::render('qa/Scorecards', [
            'scorecards' => $this->service->list($currentTeam),
            'canManage' => $request->user()->hasTeamPermission($currentTeam, TeamPermission::ManageQaScorecards),
        ]);
    }

    public function store(StoreQaScorecardRequest $request, Team $currentTeam): RedirectResponse
    {
        Gate::authorize('create', [QaScorecard::class, $currentTeam]);

        $this->service->create($currentTeam, $request->validated());

        return back()->with('success', __('Scorecard created.'));
    }

    public function update(StoreQaScorecardRequest $request, Team $currentTeam, QaScorecard $scorecard): RedirectResponse
    {
        $this->service->assertTeam($currentTeam, $scorecard);
        Gate::authorize('update', $scorecard);

        $this->service->update($scorecard, $request->validated());

        return back()->with('success', __('Scorecard saved.'));
    }

    public function clone(Request $request, Team $currentTeam, QaScorecard $scorecard): RedirectResponse
    {
        $this->service->assertTeam($currentTeam, $scorecard);
        Gate::authorize('create', [QaScorecard::class, $currentTeam]);

        $this->service->clone($scorecard);

        return back()->with('success', __('Scorecard cloned.'));
    }
}
