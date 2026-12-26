<?php

namespace App\Services\Reporting;

use App\Models\QueueEvent;
use App\Models\Team;
use App\Models\User;
use App\Services\Asterisk\AsteriskQueueMembers;
use App\Services\TeamAgents;
use Carbon\CarbonInterface;
use Throwable;

class QueueEventSync
{
    public function __construct(
        private AsteriskQueueMembers $members,
        private TeamAgents $teamAgents,
    ) {}

    /**
     * @return array{teams:int,events:int}
     */
    public function syncAll(
        CarbonInterface $from,
        CarbonInterface $to,
    ): array {
        $events = 0;
        $teams = 0;

        Team::query()
            ->whereNotNull('asterisk_key')
            ->chunkById(100, function ($chunk) use ($from, $to, &$events, &$teams): void {
                foreach ($chunk as $team) {
                    $events += $this->syncTeam($team, $from, $to);
                    $teams++;
                }
            });

        return ['teams' => $teams, 'events' => $events];
    }

    public function syncTeam(
        Team $team,
        CarbonInterface $from,
        CarbonInterface $to,
    ): int {
        $queueNames = $team->callQueues()
            ->pluck('asterisk_name')
            ->filter()
            ->values()
            ->all();
        if ($queueNames === []) {
            return 0;
        }

        try {
            $rows = $this->members->connection()
                ->table('queue_log')
                ->whereIn('queuename', $queueNames)
                ->whereBetween('time', [$from, $to])
                ->orderBy('time')
                ->get();
        } catch (Throwable) {
            return 0; // queue_log not available on this Asterisk schema
        }

        $agentIds = $this->agentUserIdsByExtension($team);
        $count = 0;

        foreach ($rows as $row) {
            $event = (string) ($row->event ?? '');
            if ($event === '') {
                continue;
            }

            $agent = (string) ($row->agent ?? '');
            $extension = $this->extensionFromAgent($agent, (string) $team->asterisk_key);
            $occurredAt = ! empty($row->time) ? Carbon::parse((string) $row->time) : null;
            $callId = (string) ($row->callid ?? '');
            $queueName = (string) ($row->queuename ?? '');

            $payload = [
                'occurred_at' => $occurredAt,
                'call_id' => $callId !== '' ? $callId : null,
                'queue_name' => $queueName !== '' ? $queueName : null,
                'agent' => $agent !== '' ? $agent : null,
                'agent_user_id' => $extension ? ($agentIds[$extension] ?? null) : null,
                'event' => $event,
                'data1' => $this->str($row->data1 ?? null),
                'data2' => $this->str($row->data2 ?? null),
                'data3' => $this->str($row->data3 ?? null),
                'data4' => $this->str($row->data4 ?? null),
                'data5' => $this->str($row->data5 ?? null),
                'hold_seconds' => $this->nullableInt($row->data1 ?? null),
                'talk_seconds' => $this->nullableInt($row->data2 ?? null),
                'position' => $this->nullableInt($row->data3 ?? null),
                'meta' => null,
            ];

            $hash = hash('sha256', implode('|', [
                $team->id,
                $payload['occurred_at']?->format('Y-m-d H:i:s') ?? '',
                $payload['call_id'] ?? '',
                $payload['queue_name'] ?? '',
                $payload['agent'] ?? '',
                $payload['event'],
                $payload['data1'] ?? '',
                $payload['data2'] ?? '',
                $payload['data3'] ?? '',
                $payload['data4'] ?? '',
                $payload['data5'] ?? '',
            ]));

            QueueEvent::query()->updateOrCreate(
                ['team_id' => $team->id, 'source_hash' => $hash],
                $payload
            );

            $count++;
        }

        return $count;
    }

    private function extensionFromAgent(
        string $agent,
        string $teamKey,
    ): ?string {
        if ($agent === '') {
            return null;
        }

        if (preg_match('/^PJSIP\/'.preg_quote($teamKey, '/').'_(\d{2,20})/', $agent, $m) === 1) {
            return $m[1];
        }

        if (preg_match('/\b(\d{2,20})\b/', $agent, $m) === 1) {
            return $m[1];
        }

        return null;
    }

    private function str(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (string) $value;
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        return (int) $value;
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
