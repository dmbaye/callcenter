<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\QaEvaluation;
use App\Models\Team;
use App\Models\User;

class QaEvaluationPolicy
{
    public function viewAny(User $user, Team $team): bool
    {
        return $user->hasTeamPermission($team, TeamPermission::ViewAllQaEvaluations)
            || $user->hasTeamPermission($team, TeamPermission::AcknowledgeQaEvaluation);
    }

    public function view(User $user, QaEvaluation $evaluation): bool
    {
        $team = $evaluation->team;

        if (! $user->belongsToTeam($team) || $evaluation->team_id !== $team->id) {
            return false;
        }

        if ($user->hasTeamPermission($team, TeamPermission::ViewAllQaEvaluations)) {
            return true;
        }

        return $evaluation->agent_id === $user->id
            && $user->hasTeamPermission($team, TeamPermission::AcknowledgeQaEvaluation);
    }

    public function create(User $user, Team $team): bool
    {
        return $user->hasTeamPermission($team, TeamPermission::CreateQaEvaluations);
    }

    public function update(User $user, QaEvaluation $evaluation): bool
    {
        $team = $evaluation->team;

        return $user->hasTeamPermission($team, TeamPermission::CreateQaEvaluations)
            && $evaluation->team_id === $team->id;
    }

    public function submit(User $user, QaEvaluation $evaluation): bool
    {
        return $this->update($user, $evaluation);
    }

    public function acknowledge(User $user, QaEvaluation $evaluation): bool
    {
        $team = $evaluation->team;

        return $evaluation->team_id === $team->id
            && $evaluation->agent_id === $user->id
            && $user->hasTeamPermission($team, TeamPermission::AcknowledgeQaEvaluation);
    }

    public function dispute(User $user, QaEvaluation $evaluation): bool
    {
        $team = $evaluation->team;

        return $evaluation->team_id === $team->id
            && $evaluation->agent_id === $user->id
            && $user->hasTeamPermission($team, TeamPermission::DisputeQaEvaluation);
    }

    public function resolveDispute(User $user, QaEvaluation $evaluation): bool
    {
        $team = $evaluation->team;

        return $evaluation->team_id === $team->id
            && $user->hasTeamPermission($team, TeamPermission::ManageQaScorecards);
    }
}
