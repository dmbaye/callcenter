<?php

namespace App\Services\Reporting;

use App\Enums\AgentState;
use App\Enums\TeamPermission;
use App\Models\AgentStateLog;
use App\Models\Team;
use App\Models\User;
use App\Services\TeamAgents;
use App\Services\Telephony\CallStats;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AgentReportService
{
    public function __construct(
        private CallStats $callStats,
        private TeamAgents $teamAgents,
    ) {}

    /**
     * @param  array<string,mixed>  $filters
     * @return array{summary:array<string,mixed>,agents:list<array<string,mixed>>}
     */
    public function overview(
        Team $team,
        array $filters,
        ?User $viewer = null,
    ): array {
        [$from, $to] = $this->range($filters);
        $canViewTeam = $viewer?->hasTeamPermission($team, TeamPermission::MonitorAgents) ?? false;
        $requestedExtension = is_string($filters['agent'] ?? null) ? $filters['agent'] : null;

        $agents = $this->teamAgents->for($team)->map(fn (User $member) => [
            'id' => $member->id,
            'name' => $member->name,
            'extension' => $member->phoneExtensionFor($team)?->extension,
        ])->filter(fn (array $a) => ! empty($a['extension']))->values();

        if (! $canViewTeam) {
            $own = $viewer?->phoneExtensionFor($team)?->extension;
            $agents = $agents->filter(fn ($a) => $a['extension'] === $own)->values();
        } elseif ($requestedExtension && $requestedExtension !== 'all') {
            $agents = $agents->filter(fn ($a) => $a['extension'] === $requestedExtension)->values();
        }

        $legs = $this->callStats->legs($team, $from, $to);
        $byExtension = $legs->filter(fn ($leg) => ! empty($leg['extension']))->groupBy('extension');

        $rows = $agents->map(function (array $agent) use ($byExtension, $team, $from, $to) {
            $agentLegs = $byExtension->get($agent['extension'], collect());
            $calls = $agentLegs->groupBy('call_id');
            $answered = $calls->filter(fn (Collection $g) => $g->contains('answered', true));
            $missed = $calls->filter(fn (Collection $g) => ! $g->contains('answered', true));
            $talkSeconds = (int) $agentLegs->where('answered', true)->sum('billsec');
            $holdSeconds = 0; // not tracked in CDR-only phase
            $acwSeconds = 0; // not tracked yet
            $stateSeconds = $this->stateSeconds($team->id, (int) $agent['id'], $from, $to);
            $readySeconds = (int) ($stateSeconds['ready'] ?? 0);
            $pausedSeconds = (int) (($stateSeconds['not_ready'] ?? 0) + ($stateSeconds['dnd'] ?? 0));
            $wrapUpSeconds = (int) ($stateSeconds['wrap_up'] ?? 0);
            $handlingSeconds = $talkSeconds + $holdSeconds + $wrapUpSeconds;

            return [
                'id' => $agent['id'],
                'name' => $agent['name'],
                'extension' => $agent['extension'],
                'offered' => $calls->count(),
                'answered' => $answered->count(),
                'missed' => $missed->count(),
                'talk_seconds' => $talkSeconds,
                'hold_seconds' => $holdSeconds,
                'acw_seconds' => $wrapUpSeconds,
                'aht_seconds' => StandardMetrics::averageHandleTime($talkSeconds, $holdSeconds, $wrapUpSeconds, $answered->count()),
                'ready_seconds' => $readySeconds,
                'paused_seconds' => $pausedSeconds,
                'wrap_up_seconds' => $wrapUpSeconds,
                'occupancy' => StandardMetrics::occupancyRate($handlingSeconds, $readySeconds),
            ];
        })->values();

        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min(100000, (int) ($filters['per_page'] ?? 25)));
        $total = $rows->count();
        $paged = $rows->forPage($page, $perPage)->values()->all();

        $summary = [
            'agents' => $total,
            'offered' => (int) $rows->sum('offered'),
            'answered' => (int) $rows->sum('answered'),
            'missed' => (int) $rows->sum('missed'),
            'talk_seconds' => (int) $rows->sum('talk_seconds'),
        ];

        return [
            'summary' => $summary,
            'agents' => $paged,
            'pagination' => [
                'total' => $total,
                'per_page' => $perPage,
                'current_page' => $page,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ];
    }

    /**
     * @return array<string,int>
     */
    private function stateSeconds(
        int $teamId,
        int $userId,
        Carbon $from,
        Carbon $to,
    ): array {
        $logs = AgentStateLog::query()
            ->where('team_id', $teamId)
            ->where('user_id', $userId)
            ->where('started_at', '<=', $to)
            ->where(function ($q) use ($from) {
                $q->whereNull('ended_at')->orWhere('ended_at', '>=', $from);
            })
            ->get(['state', 'started_at', 'ended_at']);

        $seconds = [];

        foreach ($logs as $log) {
            $start = $log->started_at?->max($from);
            $end = ($log->ended_at ?? now())->min($to);
            if (! $start || ! $end || $end->lte($start)) {
                continue;
            }

            $key = $log->state instanceof AgentState
                ? $log->state->value
                : (string) $log->state;
            $seconds[$key] = ($seconds[$key] ?? 0) + $start->diffInSeconds($end);
        }

        return $seconds;
    }

    /**
     * @param  array<string,mixed>  $filters
     * @return array{0:Carbon,1:Carbon}
     */
    private function range(array $filters): array
    {
        $to = ! empty($filters['to'])
            ? Carbon::parse((string) $filters['to'])->endOfDay()
            : now();
        $from = ! empty($filters['from'])
            ? Carbon::parse((string) $filters['from'])->startOfDay()
            : $to->copy()->subDays(6)->startOfDay();
        if ($from->gt($to)) {
            [$from, $to] = [
                $to->copy()->startOfDay(),
                $from->copy()->endOfDay(),
            ];
        }

        return [$from, $to];
    }
}
