<?php

namespace App\Http\Controllers\Qa;

use App\Enums\TeamPermission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Qa\DisputeQaEvaluationRequest;
use App\Http\Requests\Qa\StoreQaEvaluationRequest;
use App\Http\Requests\Qa\UpdateQaEvaluationRequest;
use App\Models\QaEvaluation;
use App\Models\Team;
use App\Services\Qa\QaEvaluationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class QaEvaluationController extends Controller
{
    public function __construct(private QaEvaluationService $service) {}

    public function index(Request $request, Team $currentTeam): Response
    {
        Gate::authorize('viewAny', [QaEvaluation::class, $currentTeam]);

        $data = $this->service->indexData($request, $currentTeam);
        $user = $request->user();

        return Inertia::render('qa/Evaluations', [
            'queue' => $data['queue'],
            'evaluations' => $data['evaluations'],
            'agents' => $data['agents'],
            'scorecards' => $data['scorecards'],
            'filters' => $data['filters'],
            'canCreate' => $user->hasTeamPermission($currentTeam, TeamPermission::CreateQaEvaluations),
            'canViewAll' => $data['canViewAll'],
            'canManageScorecards' => $user->hasTeamPermission($currentTeam, TeamPermission::ManageQaScorecards),
        ]);
    }

    public function store(StoreQaEvaluationRequest $request, Team $currentTeam): RedirectResponse
    {
        $evaluation = $this->service->createEvaluation($currentTeam, $request->user(), $request->validated());

        return redirect()->route('qa.evaluations.show', [$currentTeam->slug, $evaluation->id]);
    }

    public function show(Request $request, Team $currentTeam, QaEvaluation $evaluation): Response
    {
        $this->service->assertTeam($currentTeam, $evaluation);
        Gate::authorize('view', $evaluation);

        $canManage = $request->user()->hasTeamPermission($currentTeam, TeamPermission::CreateQaEvaluations);

        return Inertia::render($canManage ? 'qa/EvaluationShow' : 'qa/EvaluationDetail', [
            'evaluation' => $this->service->showPayload($evaluation, $currentTeam),
            'canManage' => $canManage,
            'canAcknowledge' => $request->user()->id === $evaluation->agent_id,
        ]);
    }

    public function update(UpdateQaEvaluationRequest $request, Team $currentTeam, QaEvaluation $evaluation): RedirectResponse
    {
        $this->service->assertTeam($currentTeam, $evaluation);
        $this->service->updateEvaluation($evaluation, $request->validated());

        return back()->with('success', __('Evaluation saved.'));
    }

    public function acknowledge(Request $request, Team $currentTeam, QaEvaluation $evaluation): RedirectResponse
    {
        $this->service->assertTeam($currentTeam, $evaluation);
        Gate::authorize('acknowledge', $evaluation);

        $this->service->acknowledge($evaluation);

        return back();
    }

    public function dispute(DisputeQaEvaluationRequest $request, Team $currentTeam, QaEvaluation $evaluation): RedirectResponse
    {
        $this->service->assertTeam($currentTeam, $evaluation);
        $this->service->dispute($evaluation, $request->validated('dispute_reason'));

        return back();
    }
}
