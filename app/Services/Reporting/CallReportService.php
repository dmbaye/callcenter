<?php

namespace App\Services\Reporting;

use App\Enums\TeamPermission;
use App\Models\CallOutcome;
use App\Models\CallSession;
use App\Models\Team;
use App\Models\User;
use App\Services\Asterisk\AsteriskQueueMembers;
use App\Services\TeamAgents;
use App\Services\Telephony\CallStats;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class CallReportService
{
    public function __construct(
        private CallStats $callStats,
        private AsteriskQueueMembers $members,
        private TeamAgents $teamAgents,
    ) {}

    /**
     * @param  array<string,mixed>  $filters
     * @return array{
     *   summary: array<string,int|float|null>,
     *   byInterval: list<array<string,mixed>>,
     *   byAgent: list<array<string,mixed>>,
     *   outcomes: list<array<string,mixed>>
     * }
     */
    public function overview(
        Team $team,
        array $filters,
        ?User $viewer = null,
    ): array {
        [$from, $to, $interval] = $this->range($filters);
        $legs = $this->legs($team, $filters, $viewer, $from, $to);

        $calls = $legs->groupBy('call_id')->map(fn (Collection $group) => [
            'id' => (string) $group->first()['call_id'],
            'direction' => (string) $group->first()['direction'],
            'started_at' => (string) $group->first()['start'],
            'answered' => $group->contains('answered', true),
            'talk_seconds' => (int) $group->where('answered', true)->max('billsec'),
            'wait_seconds' => $group->pluck('answer_seconds')->filter(fn ($v) => $v !== null)->min(),
            'extension' => $group->pluck('extension')->filter()->first(),
        ]);

        $abandonedIds = array_flip($this->callStats->abandonedCallIds($legs));
        $total = $calls->count();
        $answered = $calls->where('answered', true)->count();
        $abandoned = $calls->filter(fn (array $call, string $id) => ! $call['answered'] && isset($abandonedIds[$id]))->count();
        $missed = max(0, $total - $answered - $abandoned);
        $inbound = $calls->where('direction', 'inbound');
        $outbound = $calls->where('direction', 'outbound');

        $answeredCalls = $calls->where('answered', true);
        $talkValues = $answeredCalls->pluck('talk_seconds')->filter(fn ($v) => $v > 0)->values();
        $waitValues = $calls->pluck('wait_seconds')->filter(fn ($v) => $v !== null)->values();

        $summary = [
            'total' => $total,
            'answered' => $answered,
            'missed' => $missed,
            'abandoned' => $abandoned,
            'inbound' => $inbound->count(),
            'outbound' => $outbound->count(),
            'answer_rate' => (int) round((float) (StandardMetrics::answerRate($answered, $total) ?? 0)),
            'avg_talk_seconds' => $talkValues->isEmpty() ? null : (int) round((float) $talkValues->avg()),
            'max_talk_seconds' => $talkValues->isEmpty() ? null : (int) $talkValues->max(),
            'avg_wait_seconds' => $waitValues->isEmpty() ? null : (int) round((float) $waitValues->avg()),
            'max_wait_seconds' => $waitValues->isEmpty() ? null : (int) $waitValues->max(),
        ];

        $byInterval = $this->byInterval($calls, $interval, $from, $to);
        $byAgent = $this->byAgent($team, $legs, $filters, $viewer);
        $outcomes = $this->outcomes($team, $from, $to, $filters, $viewer);
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min(100000, (int) ($filters['per_page'] ?? 25)));
        $sorted = $calls->sortByDesc('started_at')->values();
        $total = $sorted->count();
        $details = $sorted->forPage($page, $perPage)->map(fn ($call) => [
            'id' => $call['id'],
            'started_at' => $call['started_at'],
            'direction' => $call['direction'],
            'answered' => $call['answered'],
            'talk_seconds' => $call['talk_seconds'],
            'wait_seconds' => $call['wait_seconds'],
            'extension' => $call['extension'],
        ])->values()->all();

        return [
            'summary' => $summary,
            'byInterval' => $byInterval,
            'byAgent' => $byAgent,
            'outcomes' => $outcomes,
            'calls' => [
                'data' => $details,
                'total' => $total,
                'per_page' => $perPage,
                'current_page' => $page,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ];
    }

    /**
     * @param  array<string,mixed>  $filters
     * @return Collection<int,array<string,mixed>>
     */
    public function legs(
        Team $team,
        array $filters,
        ?User $viewer,
        Carbon $from,
        Carbon $to,
    ): Collection {
        $extension = $this->visibleExtension($team, $filters, $viewer);

        $legs = $this->sessionLegs($team, $from, $to, $extension)
            ?? $this->callStats->legs($team, $from, $to, $extension);

        $direction = $filters['direction'] ?? null;
        if (in_array($direction, ['inbound', 'outbound'], true)) {
            $legs = $legs->where('direction', $direction)->values();
        }

        $status = $filters['status'] ?? null;
        if ($status === 'answered') {
            $legs = $legs->where('answered', true)->values();
        } elseif (in_array($status, ['missed', 'abandoned'], true)) {
            $abandonedIds = array_flip($this->callStats->abandonedCallIds($legs));
            $legs = $legs->filter(function (array $leg) use ($status, $abandonedIds) {
                if ($leg['answered']) {
                    return false;
                }
                $isAbandoned = isset($abandonedIds[(string) ($leg['call_id'] ?? '')]);

                return $status === 'abandoned' ? $isAbandoned : ! $isAbandoned;
            })->values();
        }

        return $legs->values();
    }

    /**
     * @param  Collection<int,array<string,mixed>>  $calls
     * @return list<array<string,mixed>>
     */
    private function byInterval(
        Collection $calls,
        string $interval,
        Carbon $from,
        Carbon $to,
    ): array {
        $format = match ($interval) {
            'hour' => 'Y-m-d H:00',
            'week' => 'o-W',
            'month' => 'Y-m',
            default => 'Y-m-d',
        };

        $labelFormat = match ($interval) {
            'hour' => 'd/m H:00',
            'week' => 'o-\\WW',
            'month' => 'm/Y',
            default => 'd/m',
        };

        $grouped = $calls->groupBy(function (array $call) use ($format) {
            return Carbon::parse($call['started_at'])->format($format);
        });

        return $grouped->map(function (Collection $group, string $key) use ($labelFormat, $interval) {
            $date = match ($interval) {
                'hour' => Carbon::createFromFormat('Y-m-d H:00', $key),
                'week' => Carbon::now()->setISODate((int) substr($key, 0, 4), (int) substr($key, 5)),
                'month' => Carbon::createFromFormat('Y-m', $key)->startOfMonth(),
                default => Carbon::createFromFormat('Y-m-d', $key),
            };

            $total = $group->count();
            $answered = $group->where('answered', true)->count();

            return [
                'key' => $key,
                'label' => $date ? $date->format($labelFormat) : $key,
                'total' => $total,
                'answered' => $answered,
                'missed' => $total - $answered,
                'inbound' => $group->where('direction', 'inbound')->count(),
                'outbound' => $group->where('direction', 'outbound')->count(),
            ];
        })->sortBy('key')->values()->all();
    }

    /**
     * @param  Collection<int,array<string,mixed>>  $legs
     * @param  array<string,mixed>  $filters
     * @return list<array<string,mixed>>
     */
    private function byAgent(
        Team $team,
        Collection $legs,
        array $filters,
        ?User $viewer,
    ): array {
        $agents = $this->teamAgents->for($team)->map(fn (User $member) => [
            'id' => $member->id,
            'name' => $member->name,
            'extension' => $member->phoneExtensionFor($team)?->extension,
        ])->filter(fn (array $a) => ! empty($a['extension']))->values()->all();

        if ($viewer && ! $viewer->hasTeamPermission($team, TeamPermission::MonitorAgents)) {
            $own = $viewer->phoneExtensionFor($team)?->extension;
            $agents = array_values(array_filter($agents, fn ($a) => $a['extension'] === $own));
        }

        return $this->callStats->perAgentDetails($legs, $agents);
    }

    /**
     * @param  array<string,mixed>  $filters
     * @return list<array<string,mixed>>
     */
    private function outcomes(
        Team $team,
        Carbon $from,
        Carbon $to,
        array $filters,
        ?User $viewer,
    ): array {
        $query = CallOutcome::query()
            ->where('team_id', $team->id)
            ->whereBetween('started_at', [$from, $to]);

        if ($viewer && ! $viewer->hasTeamPermission($team, TeamPermission::MonitorAgents)) {
            $query->where('user_id', $viewer->id);
        }

        $direction = $filters['direction'] ?? null;
        if (in_array($direction, ['inbound', 'outbound'], true)) {
            $query->where('direction', $direction);
        }

        return $query
            ->selectRaw('outcome, COUNT(*) as count')
            ->groupBy('outcome')
            ->orderByDesc('count')
            ->get()
            ->map(fn ($row) => ['outcome' => (string) $row->outcome, 'count' => (int) $row->count])
            ->values()
            ->all();
    }

    /**
     * @param  array<string,mixed>  $filters
     * @return array{0:Carbon,1:Carbon,2:string}
     */
    public function range(array $filters): array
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

        $interval = (string) ($filters['interval'] ?? 'day');
        if (! in_array($interval, ['hour', 'day', 'week', 'month'], true)) {
            $interval = 'day';
        }

        return [$from, $to, $interval];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function exportRows(
        Team $team,
        array $filters,
        ?User $viewer = null,
    ): Collection {
        [$from, $to, $interval] = $this->range($filters);
        $legs = $this->legs($team, $filters, $viewer, $from, $to);

        return $legs->groupBy('call_id')->map(function ($group) {
            $first = $group->first();
            $answered = $group->contains('answered', true);

            return [
                'started_at' => (string) $first['start'],
                'direction' => (string) $first['direction'],
                'extension' => (string) ($first['extension'] ?? ''),
                'number' => (string) ($first['number'] ?? ''),
                'name' => (string) ($first['name'] ?? ''),
                'answered' => $answered ? 'yes' : 'no',
                'talk_seconds' => (int) $group->where('answered', true)->max('billsec'),
                'wait_seconds' => $group->pluck('answer_seconds')->filter(fn ($v) => $v !== null)->min() ?? '',
            ];
        })->sortByDesc('started_at')->values();
    }

    /**
     * Normalized call sessions as leg-shaped rows (fallback source of truth).
     *
     * @return Collection<int,array<string,mixed>>|null
     */
    private function sessionLegs(
        Team $team,
        Carbon $from,
        Carbon $to,
        ?string $extension,
    ): ?Collection {
        try {
            if (! Schema::hasTable('call_sessions')) {
                return null;
            }

            $query = CallSession::query()
                ->where('team_id', $team->id)
                ->whereBetween('started_at', [$from, $to])
                ->when($extension, fn ($q) => $q->where('agent_extension', $extension));

            if (! $query->exists()) {
                return null;
            }

            return $query->get()->map(fn (CallSession $s) => [
                'id' => (string) ($s->uniqueid ?? $s->linkedid),
                'call_id' => (string) $s->linkedid,
                'extension' => $s->agent_extension,
                'direction' => (string) $s->direction,
                'is_campaign' => (bool) data_get($s->meta, 'is_campaign', false),
                'name' => (string) ($s->caller_name ?? $s->caller ?? ''),
                'number' => (string) ($s->caller ?? ''),
                'start' => optional($s->started_at)->toDateTimeString() ?? '',
                'answered' => (bool) $s->is_answered,
                'billsec' => (int) $s->talk_seconds,
                'duration' => (int) $s->duration_seconds,
                'answer_seconds' => $s->ring_seconds !== null ? (int) $s->ring_seconds : null,
            ])->values();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string,mixed>  $filters
     */
    private function visibleExtension(
        Team $team,
        array $filters,
        ?User $viewer,
    ): ?string {
        $requested = $filters['agent'] ?? null;
        $canViewTeam = $viewer?->hasTeamPermission($team, TeamPermission::MonitorAgents)
            ?? false;

        if ($canViewTeam) {
            if (is_string($requested) && $requested !== '' && $requested !== 'all') {
                $allowed = $this->teamAgents->for($team)
                    ->map(fn (User $m) => $m->phoneExtensionFor($team)?->extension)
                    ->filter()
                    ->values()
                    ->all();

                return in_array($requested, $allowed, true) ? $requested : null;
            }

            return null; // all team
        }

        return $viewer?->phoneExtensionFor($team)?->extension;
    }
}
