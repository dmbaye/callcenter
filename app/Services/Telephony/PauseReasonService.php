<?php

namespace App\Services\Telephony;

use App\Models\PauseReason;
use App\Models\Team;
use Illuminate\Validation\ValidationException;

class PauseReasonService
{
    /**
     * @return list<array{id:int,name:string,inUse:int}>
     */
    public function list(Team $team): array
    {
        return $team->pauseReasons()->withCount([
            'agentStatuses as in_use' => fn ($query) => $query->where('state', 'not_ready'),
        ])->get()->map(fn (PauseReason $reason) => [
            'id' => $reason->id,
            'name' => $reason->name,
            'inUse' => (int) $reason->in_use,
        ])->all();
    }

    public function create(Team $team, string $name): void
    {
        if ($team->pauseReasons()->count() >= (int) config('agents.max_pause_reasons', 30)) {
            throw ValidationException::withMessages(['name' => 'Vous avez atteint le nombre maximum de motifs.']);
        }

        $team->pauseReasons()->create([
            'name' => $name,
            'position' => (int) $team->pauseReasons()->max('position') + 1,
        ]);
    }

    /**
     * @param  list<int>  $ids
     */
    public function reorder(Team $team, array $ids): void
    {
        foreach (array_values(array_unique($ids)) as $position => $id) {
            $team->pauseReasons()->whereKey($id)->update(['position' => $position]);
        }
    }
}
