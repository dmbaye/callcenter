<?php

namespace App\Services\Reporting;

use App\Models\CallSession;
use App\Models\Team;
use App\Models\User;
use App\Services\TeamAgents;
use App\Services\Telephony\CallStats;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class CallSessionSync
{
    public function __construct(
        private CallStats $callStats,
        private TeamAgents $teamAgents,
    ) {}

    /**
     * @return array{teams:int,sessions:int}
     */
    public function syncAll(
        CarbonInterface $from,
        CarbonInterface $to,
    ): array {
        $sessions = 0;
        $teams = 0;

        Team::query()->whereNotNull('asterisk_key')->chunkById(100, function ($chunk) use ($from, $to, &$sessions, &$teams): void {
            foreach ($chunk as $team) {
                $sessions += $this->syncTeam($team, $from, $to);
                $teams++;
            }
        });

        return ['teams' => $teams, 'sessions' => $sessions];
    }

    public function syncTeam(
        Team $team,
        CarbonInterface $from,
        CarbonInterface $to,
    ): int {
        $legs = $this->callStats->legs($team, $from, $to);
        $agentIds = $this->agentUserIdsByExtension($team);
        $count = 0;

        $legs->groupBy('call_id')->each(function (Collection $group) use ($team, $agentIds, &$count): void {
            $first = $group->sortBy('start')->first();
            if (! is_array($first)) {
                return;
            }

            $answered = $group->contains(fn (array $leg) => (bool) $leg['answered']);
            $answeredLeg = $group->where('answered', true)->sortBy('start')->first();
            $extension = $group->pluck('extension')->filter()->first();
            $startedAt = ! empty($first['start']) ? Carbon::parse((string) $first['start']) : null;
            $answeredAt = $answeredLeg && ! empty($answeredLeg['start'])
                ? Carbon::parse((string) $answeredLeg['start'])->addSeconds(max(0, (int) ($answeredLeg['answer_seconds'] ?? 0)))
                : null;
            $duration = (int) $group->max('duration');
            $endedAt = $startedAt?->copy()->addSeconds(max(0, $duration));

            $status = $answered ? 'answered' : 'missed';
            $direction = (string) ($first['direction'] ?? 'inbound');
            $isCampaign = (bool) ($first['is_campaign'] ?? false);
            $ringSeconds = max(0, (int) ($group->pluck('answer_seconds')->filter(fn ($v) => $v !== null)->min() ?? 0));
            $slaTarget = ReportingSettings::serviceLevelTargetSeconds($team);

            CallSession::query()->updateOrCreate(
                [
                    'team_id' => $team->id,
                    'linkedid' => (string) $first['call_id'],
                ],
                [
                    'uniqueid' => (string) ($first['id'] ?? $first['call_id']),
                    'direction' => in_array($direction, StandardMetrics::DIRECTIONS, true) ? $direction : 'inbound',
                    'status' => $status,
                    'disposition' => $answered ? 'ANSWERED' : 'NO ANSWER',
                    'hangup_reason' => null,
                    'queue_name' => null,
                    'campaign_id' => null,
                    'agent_user_id' => $extension ? ($agentIds[(string) $extension] ?? null) : null,
                    'agent_extension' => $extension ? (string) $extension : null,
                    'caller' => (string) ($first['number'] ?? ''),
                    'callee' => null,
                    'caller_name' => (string) ($first['name'] ?? ''),
                    'started_at' => $startedAt,
                    'answered_at' => $answeredAt,
                    'ended_at' => $endedAt,
                    'ring_seconds' => $ringSeconds,
                    'talk_seconds' => (int) $group->where('answered', true)->max('billsec'),
                    'hold_seconds' => 0,
                    'acw_seconds' => 0,
                    'duration_seconds' => $duration,
                    'is_answered' => $answered,
                    'is_abandoned' => false,
                    'within_service_level' => $answered ? $ringSeconds <= $slaTarget : null,
                    'call_outcome_id' => null,
                    'outcome' => null,
                    'meta' => [
                        'is_campaign' => $isCampaign,
                        'leg_count' => $group->count(),
                        'leg_uniqueids' => $group->pluck('id')->filter()->values()->all(),
                    ],
                ]
            );

            $count++;
        });

        return $count;
    }

    /**
     * @return array<string,int>
     */
    private function agentUserIdsByExtension(Team $team): array
    {
        $map = [];

        foreach ($this->teamAgents->for($team) as $member) {
            if (! $member instanceof User) {
                continue;
            }

            $extension = $member->phoneExtensionFor($team)?->extension;
            if ($extension) {
                $map[(string) $extension] = $member->id;
            }
        }

        return $map;
    }
}
