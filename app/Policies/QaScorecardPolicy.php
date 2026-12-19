<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\QaScorecard;
use App\Models\Team;
use App\Models\User;

class QaScorecardPolicy
{
    public function viewAny(User $user, Team $team): bool
    {
        return $user->hasTeamPermission($team, TeamPermission::ManageQaScorecards)
            || $user->hasTeamPermission($team, TeamPermission::CreateQaEvaluations);
    }

    public function view(User $user, QaScorecard $scorecard): bool
    {
        return $user->belongsToTeam($scorecard->team)
            && $scorecard->team_id === $scorecard->team->id
            && $this->viewAny($user, $scorecard->team);
    }

    public function create(User $user, Team $team): bool
    {
        return $user->hasTeamPermission($team, TeamPermission::ManageQaScorecards);
    }

    public function update(User $user, QaScorecard $scorecard): bool
    {
        return $scorecard->team_id === $scorecard->team->id
            && $user->hasTeamPermission($scorecard->team, TeamPermission::ManageQaScorecards);
    }

    public function delete(User $user, QaScorecard $scorecard): bool
    {
        return $this->update($user, $scorecard);
    }
}
