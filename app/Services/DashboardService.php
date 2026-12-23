<?php

namespace App\Services;

use App\Enums\AgentState;
use App\Enums\ContactStatus;
use App\Enums\TeamPermission;
use App\Enums\TeamRole;
use App\Models\AgentStateLog;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Meeting;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Services\Asterisk\AsteriskAmi;
use App\Services\Asterisk\AsteriskQueueMembers;
use App\Services\Campaigns\CampaignStats;
use App\Services\Telephony\CallStats;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public function __construct(
        private AsteriskQueueMembers $members,
        private CallStats $stats,
        private TeamAgents $agents,
        private CampaignStats $campaignStats,
    ) {}

    public function for(Request $request, User $user, Team $team): array
    {
        $role = $user->teamRole($team);
        $shared = ['pendingInvitations' => $this->pendingInvitations($user)];
        $wantsPersonal = $request->query('view') === 'agent';

        if ($team->isInternalOnly()) {
            return ['component' => 'dashboard/Internal', 'props' => $this->internal($user, $team, $shared)];
        }

        $range = (string) $request->query('range', '7d');

        if (! $wantsPersonal && $role?->isAtLeast(TeamRole::Admin)) {
            return ['component' => 'dashboard/Admin', 'props' => $this->admin($team, $shared, $range)];
        }

        if (! $wantsPersonal && $role === TeamRole::Supervisor) {
            return ['component' => 'dashboard/Supervisor', 'props' => $this->supervisor($team, $shared, $range)];
        }

        return ['component' => 'dashboard/Agent', 'props' => $this->agent($user, $team, $shared + [
            'teamViewAvailable' => (bool) $role?->hasPermission(TeamPermission::MonitorAgents),
        ])];
    }

    /** @param array<string, mixed> $shared */
    private function admin(Team $team, array $shared, string $range = '7d'): array
    {
        $agentMembers = $this->agents->members($team);
        $withExtension = $agentMembers->filter(fn (User $user) => $user->phoneExtensionFor($team) !== null);

        [$range, $days, $start, $end] = $this->range($range);
        $allPeriodLegs = $this->stats->legs($team, $start, $end);
        $periodLegs = $allPeriodLegs->where('direction', '!=', 'internal')->values();
        $prevEnd = $start->copy()->subSecond();
        $prevStart = $days === 1 ? $prevEnd->copy()->startOfDay() : $prevEnd->copy()->subDays($days - 1)->startOfDay();
        $previousLegs = $this->stats->legs($team, $prevStart, $prevEnd)->where('direction', '!=', 'internal')->values();

        $memberships = $team->memberships()->get(['id', 'role']);
        $outboundQueueIds = $this->outboundQueueIds($team);
        $summary = $this->stats->summary($periodLegs);
        $previous = $this->stats->summary($previousLegs);
        $queues = $this->queueStats($team, $start, $end, $outboundQueueIds);
        $queueAbandoned = collect($queues)->sum('abandoned');
        $summary['missed'] = max(0, $summary['missed'] - $queueAbandoned);
        $summary['abandoned'] = $queueAbandoned;

        return $shared + [
            'filters' => ['range' => $range],
            'today' => $summary,
            'week' => $summary,
            'previous' => $previous,
            'daily' => $this->stats->daily($periodLegs, $days),
            'roster' => $this->roster($team, $withExtension, $periodLegs),
            'roles' => collect(TeamRole::cases())->mapWithKeys(fn (TeamRole $r) => [$r->value => $memberships->where('role', $r)->count()])->all(),
            'setup' => [
                'members' => $memberships->count(),
                'without_extension' => $agentMembers->diff($withExtension)->pluck('name')->values()->all(),
                'without_queue' => $withExtension->filter(fn (User $user) => $user->teamQueues($team)->isEmpty())->pluck('name')->values()->all(),
            ],
            'queues' => $queues,
            'serviceLevel' => $this->serviceLevel($team, $outboundQueueIds),
            'outboundCampaigns' => $this->outboundCampaigns($team),
            'csat' => $this->csat($team),
            'callbacksWaiting' => CampaignContact::query()
                ->whereIn('campaign_id', $team->campaigns()->where('kind', Campaign::KIND_CALLBACK)->select('id'))
                ->whereIn('status', [ContactStatus::Pending->value, ContactStatus::Reserved->value, ContactStatus::Callback->value])
                ->count(),
        ];
    }

    /** @param array<string, mixed> $shared */
    private function supervisor(Team $team, array $shared, string $range = '7d'): array
    {
        [$range, $days, $start, $end] = $this->range($range);
        $allPeriodLegs = $this->stats->legs($team, $start, $end);
        $periodLegs = $allPeriodLegs->where('direction', '!=', 'internal')->values();
        $prevEnd = $start->copy()->subSecond();
        $prevStart = $days === 1 ? $prevEnd->copy()->startOfDay() : $prevEnd->copy()->subDays($days - 1)->startOfDay();
        $previousLegs = $this->stats->legs($team, $prevStart, $prevEnd)->where('direction', '!=', 'internal')->values();
        $outboundQueueIds = $this->outboundQueueIds($team);

        return $shared + [
            'filters' => ['range' => $range],
            'today' => $this->stats->summary($periodLegs),
            'previous' => $this->stats->summary($previousLegs),
            'roster' => $this->roster($team, $this->agents->for($team), $periodLegs),
            'missedList' => $this->stats->missedCalls($allPeriodLegs, 10),
            'outboundCampaigns' => $this->outboundCampaigns($team),
            'queues' => $this->queueStats($team, $start, $end, $outboundQueueIds),
            'serviceLevel' => $this->serviceLevel($team, $outboundQueueIds),
        ];
    }

    /** @param array<string, mixed> $shared */
    private function agent(User $user, Team $team, array $shared): array
    {
        $extension = $user->phoneExtensionFor($team)?->extension;
        $allLegs = $extension !== null ? $this->stats->legs($team, now()->startOfDay(), now()->endOfDay(), $extension) : collect();
        $legs = $allLegs->where('direction', '!=', 'internal')->values();
        $summary = $this->stats->summary($legs);
        $outboundQueueIds = $this->outboundQueueIds($team);

        return $shared + [
            'totalCalls' => $summary['total'],
            'answeredCalls' => $summary['answered'],
            'missedCalls' => $summary['missed'],
            'avgTalkSeconds' => $summary['avg_talk_seconds'],
            'recentCalls' => $this->stats->recentCalls($allLegs, 6),
            'missedList' => $this->stats->missedCalls($allLegs, 10),
            'talkSeconds' => (int) $legs->where('answered', true)->sum('billsec'),
            'hasExtension' => $extension !== null,
            'myDay' => $this->stateTotals($user, $team),
            'meetings' => $this->todaysMeetings($user, $team),
            'myQueues' => $this->agentQueues($user, $team, $outboundQueueIds),
            'serviceLevel' => $this->serviceLevel($team, $outboundQueueIds),
        ];
    }

    private function range(string $range): array
    {
        $days = match ($range) {
            'today' => 1,
            '30d' => 30,
            default => 7,
        };
        $range = in_array($range, ['today', '7d', '30d'], true) ? $range : '7d';
        $start = $days === 1 ? now()->startOfDay() : now()->subDays($days - 1)->startOfDay();

        return [$range, $days, $start, now()->endOfDay()];
    }

    private function outboundQueueIds(Team $team): array
    {
        return Campaign::query()
            ->where('team_id', $team->id)
            ->where('kind', Campaign::KIND_OUTBOUND)
            ->whereNotNull('call_queue_id')
            ->pluck('call_queue_id')
            ->all();
    }

    private function outboundCampaigns(Team $team): array
    {
        return Campaign::query()
            ->where('team_id', $team->id)
            ->where('kind', Campaign::KIND_OUTBOUND)
            ->with('queue:id,asterisk_name,name')
            ->withCount('contacts')
            ->orderBy('name')
            ->get()
            ->map(function (Campaign $c) {
                $stats = $this->campaignStats->dashboardSummary($c);

                return [
                    'id' => $c->id,
                    'name' => $c->name,
                    'status' => $c->status?->value,
                    'status_label' => $c->status?->label() ?? (string) $c->status?->value,
                    'contacts_count' => $c->contacts_count,
                    'queue' => $c->queue?->name,
                    'attempts' => $stats['attempts'],
                    'connected' => $stats['connected'],
                    'connect_rate' => $stats['connect_rate'],
                    'conversion_rate' => $stats['conversion_rate'],
                    'abandon_rate' => $stats['abandon_rate'],
                    'penetration' => $stats['penetration'],
                    'callable_now' => $stats['callable_now'],
                ];
            })
            ->values()
            ->all();
    }

    private function stateTotals(User $user, Team $team): array
    {
        $dayStart = now()->startOfDay();
        $now = now();

        return AgentStateLog::query()
            ->where('team_id', $team->id)
            ->where('user_id', $user->id)
            ->where('started_at', '<', $now)
            ->where(fn ($query) => $query->whereNull('ended_at')->orWhere('ended_at', '>', $dayStart))
            ->get()
            ->groupBy(fn (AgentStateLog $log) => $log->state->value)
            ->map(fn (Collection $logs, string $state) => [
                'state' => $state,
                'label' => AgentState::from($state)->label(),
                'seconds' => (int) $logs->sum(fn (AgentStateLog $log) => max(0, (int) $log->started_at->max($dayStart)
                    ->diffInSeconds(($log->ended_at ?? $now)->min($now)))),
            ])
            ->filter(fn (array $row) => $row['seconds'] > 0)
            ->sortByDesc('seconds')
            ->values()
            ->all();
    }

    private function internal(User $user, Team $team, array $shared): array
    {
        $members = $team->members()
            ->with(['phoneExtensions' => fn ($query) => $query->where('team_id', $team->id)])
            ->orderBy('name')
            ->get(['users.id', 'users.name', 'users.email', 'users.avatar_path', 'users.job_title', 'users.department', 'users.phone']);

        return $shared + [
            'me' => ['extension' => $user->phoneExtensionFor($team)?->extension],
            'colleagues' => $members
                ->reject(fn (User $member) => $member->is($user))
                ->map(fn (User $member) => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'email' => $member->email,
                    'avatar' => $member->avatar,
                    'jobTitle' => $member->job_title,
                    'department' => $member->department,
                    'role' => $member->pivot->role instanceof TeamRole ? $member->pivot->role->label() : TeamRole::tryFrom((string) $member->pivot->role)?->label(),
                    'extension' => $member->phoneExtensions->first()?->extension,
                ])
                ->values()
                ->all(),
            'meetings' => $this->todaysMeetings($user, $team),
            'canManage' => (bool) $user->teamRole($team)?->isAtLeast(TeamRole::Admin),
        ];
    }

    private function todaysMeetings(User $user, Team $team): array
    {
        return $team->meetings()
            ->withCount('invitees')
            ->whereNull('ended_at')
            ->whereNull('cancelled_at')
            ->where(fn ($query) => $query->where('created_by', $user->id)
                ->orWhereHas('invitees', fn ($invitee) => $invitee->where('users.id', $user->id)))
            ->where(fn ($query) => $query->whereNotNull('started_at')
                ->orWhereBetween('scheduled_at', [now()->startOfDay(), now()->endOfDay()]))
            ->orderByRaw('started_at is null')
            ->orderBy('scheduled_at')
            ->limit(10)
            ->get()
            ->filter(fn (Meeting $meeting) => $meeting->isLive() || $meeting->plannedEnd()?->isFuture())
            ->take(4)
            ->map(fn (Meeting $meeting) => [
                'uuid' => $meeting->uuid,
                'title' => $meeting->title,
                'scheduledAt' => $meeting->scheduled_at?->toIso8601String(),
                'durationMinutes' => $meeting->duration_minutes,
                'live' => $meeting->isLive(),
                'participants' => $meeting->invitees_count + 1,
            ])
            ->values()
            ->all();
    }

    private function roster(Team $team, iterable $users, Collection $legs): array
    {
        $users = collect($users)->values();
        $presence = $this->members->statusesFor($users, $team);

        $rows = $users->map(fn (User $user) => [
            'id' => $user->id,
            'name' => $user->name,
            'extension' => $user->phoneExtensionFor($team)->extension,
            'role' => $user->pivot->role instanceof TeamRole ? $user->pivot->role->value : (string) $user->pivot->role,
        ])->all();

        return array_map(fn (array $row) => [
            ...$row,
            'presence' => $presence[$row['id']] ?? AsteriskQueueMembers::OFFLINE,
        ], $this->stats->perAgent($legs, $rows));
    }

    private function csat(Team $team): array
    {
        $row = $team->surveys()
            ->where('created_at', '>=', now()->subDays(7))
            ->selectRaw('count(*) as responses, avg(score) as average, sum(case when score >= 4 then 1 else 0 end) as satisfied')
            ->first();

        $responses = (int) ($row->responses ?? 0);

        return [
            'average' => $responses > 0 ? round((float) $row->average, 1) : null,
            'responses' => $responses,
            'satisfied' => $responses > 0 ? (int) round(((int) $row->satisfied) * 100 / $responses) : 0,
        ];
    }

    private function agentQueues(User $user, Team $team, array $excludeQueueIds = []): array
    {
        $queues = $team->callQueues()
            ->whereHas('members', fn ($query) => $query->where('users.id', $user->id))
            ->when($excludeQueueIds !== [], fn ($query) => $query->whereNotIn('id', $excludeQueueIds))
            ->orderBy('name')
            ->get(['id', 'name', 'asterisk_name']);

        if ($queues->isEmpty()) {
            return [];
        }

        try {
            $queueState = app(AsteriskAmi::class)->snapshot()['queues']['queues'] ?? [];
        } catch (\Throwable) {
            $queueState = [];
        }

        $target = (int) $team->service_level_target;
        $enabled = (bool) $team->service_level_enabled;

        return $queues->map(function ($queue) use ($queueState, $target, $enabled): array {
            $params = $queueState[$queue->asterisk_name] ?? [];
            $completed = (int) ($params['Completed'] ?? 0);
            $abandoned = (int) ($params['Abandoned'] ?? 0);
            $total = $completed + $abandoned;
            $within = isset($params['ServicelevelPerf']) ? $completed * ((float) $params['ServicelevelPerf']) / 100 : null;

            return [
                'id' => $queue->id,
                'name' => $queue->name,
                'serviceLevel' => $enabled ? [
                    'target' => $target,
                    'percent' => $within !== null && $total > 0 ? round($within / $total * 100, 1) : null,
                ] : null,
            ];
        })->values()->all();
    }

    private function serviceLevel(Team $team, array $excludeQueueIds = []): ?array
    {
        if (! $team->service_level_enabled) {
            return null;
        }

        try {
            $hasTodayCalls = DB::connection(config('asterisk.connection', 'asterisk'))
                ->table('cdr')
                ->where('accountcode', $team->asterisk_key)
                ->where('lastapp', 'Queue')
                ->where('start', '>=', now()->startOfDay())
                ->exists();
        } catch (\Throwable) {
            $hasTodayCalls = true;
        }

        if (! $hasTodayCalls) {
            return ['target' => (int) $team->service_level_target, 'percent' => null];
        }

        $queueNames = $team->callQueues()
            ->when($excludeQueueIds !== [], fn ($q) => $q->whereNotIn('id', $excludeQueueIds))
            ->pluck('asterisk_name')
            ->all();

        try {
            $ami = app(AsteriskAmi::class)->snapshot();
            $queueState = $ami['queues']['queues'] ?? [];
        } catch (\Throwable) {
            return ['target' => (int) $team->service_level_target, 'percent' => null];
        }

        $measured = collect($queueNames)->map(function (string $name) use ($queueState) {
            $params = $queueState[$name] ?? [];
            $completed = (int) ($params['Completed'] ?? 0);
            $abandoned = (int) ($params['Abandoned'] ?? 0);
            $within = isset($params['ServicelevelPerf']) ? $completed * ((float) $params['ServicelevelPerf']) / 100 : null;
            $total = $completed + $abandoned;

            return ['total' => $total, 'within' => $within];
        })->filter(fn (array $q) => $q['within'] !== null && $q['total'] > 0);

        $total = $measured->sum('total');
        $within = $measured->sum('within');

        return [
            'target' => (int) $team->service_level_target,
            'percent' => $total > 0 ? round($within / $total * 100, 1) : null,
        ];
    }

    private function queueStats(Team $team, $start, $end, array $excludeQueueIds = []): array
    {
        $queues = $team->callQueues()
            ->when($excludeQueueIds !== [], fn ($q) => $q->whereNotIn('id', $excludeQueueIds))
            ->orderBy('name')
            ->get(['id', 'name', 'asterisk_name']);

        if ($queues->isEmpty()) {
            return [];
        }

        $conn = $this->members->connection();

        return $queues->map(function ($queue) use ($conn, $team, $start, $end) {
            $rows = $conn->table('cdr')
                ->where('accountcode', $team->asterisk_key)
                ->where('lastapp', 'Queue')
                ->where('dst', $queue->asterisk_name)
                ->whereBetween('start', [$start, $end])
                ->get(['disposition', 'billsec', 'uniqueid']);

            $calls = $rows->groupBy('uniqueid');
            $answeredIds = $calls->filter(fn ($legs) => $legs->contains('disposition', 'ANSWERED'))->keys()->flip();

            $abandonedIds = collect();
            try {
                $abandonedIds = $conn->table('queue_log')
                    ->where('queuename', $queue->asterisk_name)
                    ->where('event', 'ABANDON')
                    ->whereBetween('time', [$start, $end])
                    ->pluck('callid')
                    ->filter()
                    ->unique()
                    ->flip();
            } catch (\Throwable) {
                $abandonedIds = collect();
            }

            $total = $calls->count();
            $answered = $answeredIds->count();
            $abandoned = $calls->keys()->filter(fn ($id) => ! isset($answeredIds[$id]) && isset($abandonedIds[$id]))->count();

            return [
                'id' => $queue->id,
                'name' => $queue->name,
                'total' => $total,
                'answered' => $answered,
                'missed' => max(0, $total - $answered - $abandoned),
                'abandoned' => $abandoned,
                'answer_rate' => $total > 0 ? (int) round($answered / $total * 100) : 0,
            ];
        })->values()->all();
    }

    private function pendingInvitations(User $user)
    {
        return TeamInvitation::query()->with(['inviter:id,name', 'team:id,name,slug'])
            ->where('email', $user->email)->whereNull('accepted_at')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now()))
            ->latest()->get()->map(fn (TeamInvitation $invitation) => [
                'code' => $invitation->code,
                'inviterName' => $invitation->inviter->name,
                'team' => ['name' => $invitation->team->name, 'slug' => $invitation->team->slug],
            ]);
    }
}
