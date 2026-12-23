<?php

namespace App\Http\Controllers;

use App\Enums\AgentState;
use App\Http\Requests\AgentLogFilterRequest;
use App\Models\AgentStateLog;
use App\Models\QueueEvent;
use App\Models\Team;
use App\Models\User;
use App\Services\Reporting\QueueEventSync;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Agent status log for owners, admins and supervisors: every period an
 * agent spent in Prêt, Non prêt (with its reason), Post-appel, Ne pas
 * déranger or Déconnecté, with time-in-state totals per agent and per
 * pause reason over the selected days.
 */
class AgentLogsController extends Controller
{
    /** Longest range the totals are computed over, in days. */
    private const MAX_RANGE_DAYS = 92;

    public function index(AgentLogFilterRequest $request, Team $currentTeam): Response
    {
        Gate::authorize('monitorAgents', $currentTeam);

        $filters = $request->filters();

        $today = CarbonImmutable::today();
        $from = isset($filters['from']) ? CarbonImmutable::parse($filters['from'])->startOfDay() : $today;
        $to = isset($filters['to']) ? CarbonImmutable::parse($filters['to'])->startOfDay() : $today;

        if ($to->lessThan($from)) {
            [$from, $to] = [$to, $from];
        }

        if ($from->diffInDays($to) >= self::MAX_RANGE_DAYS) {
            $from = $to->subDays(self::MAX_RANGE_DAYS - 1);
        }

        $start = $from;
        $end = $to->addDay();
        $now = CarbonImmutable::now();

        $query = fn (): Builder => AgentStateLog::query()
            ->where('team_id', $currentTeam->id)
            // Periods that overlap the range, including the ones still running.
            ->where('started_at', '<', $end)
            ->where(fn (Builder $q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', $start))
            ->when($filters['agent'] ?? null, fn (Builder $q, $agent) => $q->where('user_id', $agent))
            ->when($filters['state'] ?? null, fn (Builder $q, $state) => $q->where('state', $state));

        $logs = $query()
            ->with('user:id,name')
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 10))
            ->withQueryString()
            ->through(fn (AgentStateLog $log) => [
                'id' => $log->id,
                'user_id' => $log->user_id,
                'user_name' => $log->user?->name,
                'state' => $log->state->value,
                'state_label' => $log->state->label(),
                'reason' => $log->reason,
                'started_at' => $log->started_at->toIso8601String(),
                'ended_at' => $log->ended_at?->toIso8601String(),
                'duration' => (int) $log->started_at->diffInSeconds($log->ended_at ?? $now),
                'ongoing' => $log->ended_at === null,
            ]);

        $ringNoAnswers = $this->ringNoAnswers($request, $currentTeam, $start, $end, $filters);

        return Inertia::render('agent-logs/Index', [
            'logs' => $logs,
            ...$this->totals($query(), $start, $end, $now),
            'ringNoAnswers' => $ringNoAnswers,
            'filters' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'agent' => isset($filters['agent']) ? (int) $filters['agent'] : null,
                'state' => $filters['state'] ?? null,
            ],
            'agents' => $currentTeam->members()->orderBy('users.name')->get(['users.id', 'users.name'])
                ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])
                ->values(),
            'states' => collect(AgentState::cases())
                ->map(fn (AgentState $state) => ['value' => $state->value, 'label' => $state->label()])
                ->values(),
            'maxRangeDays' => self::MAX_RANGE_DAYS,
        ]);
    }

    /**
     * Time in each state per agent and time per pause reason. Periods are
     * clipped to the range, so a pause that started yesterday only counts
     * the part spent today.
     *
     * @return array{summary: array<string, int>, perAgent: list<array<string, mixed>>, reasons: list<array<string, mixed>>}
     */
    private function totals(Builder $query, CarbonInterface $start, CarbonInterface $end, CarbonInterface $now): array
    {
        $agents = [];
        $reasons = [];
        $summary = ['pause_seconds' => 0, 'pauses' => 0, 'longest_pause' => 0, 'agents' => 0];

        $query->with('user:id,name')
            ->lazyById(500)
            ->each(function (AgentStateLog $log) use (&$agents, &$reasons, &$summary, $start, $end, $now) {
                $periodStart = $log->started_at->max($start);
                $periodEnd = ($log->ended_at ?? $now)->min($end)->min($now);
                $seconds = max(0, (int) $periodStart->diffInSeconds($periodEnd, false));
                $state = $log->state;

                $agents[$log->user_id] ??= [
                    'user_id' => $log->user_id,
                    'name' => $log->user?->name ?? '—',
                    'seconds' => array_fill_keys(array_map(fn (AgentState $s) => $s->value, AgentState::cases()), 0),
                    'pauses' => 0,
                    'longest_pause' => 0,
                ];
                $agents[$log->user_id]['seconds'][$state->value] += $seconds;

                if ($state === AgentState::NotReady) {
                    $agents[$log->user_id]['pauses']++;
                    $agents[$log->user_id]['longest_pause'] = max($agents[$log->user_id]['longest_pause'], $seconds);

                    $label = $log->reason ?: AgentState::NotReady->label();
                    $reasons[$label] ??= ['reason' => $label, 'count' => 0, 'seconds' => 0];
                    $reasons[$label]['count']++;
                    $reasons[$label]['seconds'] += $seconds;

                    $summary['pauses']++;
                    $summary['pause_seconds'] += $seconds;
                    $summary['longest_pause'] = max($summary['longest_pause'], $seconds);
                }
            });

        $summary['agents'] = count($agents);

        return [
            'summary' => $summary,
            'perAgent' => collect($agents)->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all(),
            'reasons' => collect($reasons)->sortByDesc('seconds')->values()->all(),
        ];
    }

    /**
     * Calls that rang an agent but were not answered by that agent.
     *
     * @param  array<string, mixed>  $filters
     * @return array{data:list<array<string,mixed>>, total:int, per_page:int, current_page:int, last_page:int}
     */
    private function ringNoAnswers(Request $request, Team $currentTeam, CarbonInterface $start, CarbonInterface $end, array $filters): array
    {
        try {
            app(QueueEventSync::class)->syncTeam($currentTeam, $start->toMutable(), $end->toMutable());
        } catch (\Throwable) {
            // Best effort: show whatever is already synced.
        }

        $perPage = max(10, min(100, (int) $request->integer('no_answer_per_page', 10)));
        $page = max(1, (int) $request->integer('no_answer_page', 1));

        $query = QueueEvent::query()
            ->where('team_id', $currentTeam->id)
            ->where('event', 'RINGNOANSWER')
            ->where('occurred_at', '>=', $start)
            ->where('occurred_at', '<', $end)
            ->when($filters['agent'] ?? null, fn (Builder $q, $agent) => $q->where('agent_user_id', $agent))
            ->with('agentUser:id,name')
            ->orderByDesc('occurred_at');

        $paginator = $query->paginate($perPage, ['*'], 'no_answer_page', $page);
        $events = collect($paginator->items());

        if ($events->isEmpty() && $paginator->total() === 0) {
            $fallback = $this->ringNoAnswersFromQueueLog($currentTeam, $start, $end, $filters);
            $total = $fallback->count();
            $lastPage = max(1, (int) ceil($total / $perPage));
            $page = min($page, $lastPage);
            $events = $fallback->forPage($page, $perPage)->values();
            $from = $total === 0 ? null : (($page - 1) * $perPage) + 1;
            $to = $total === 0 ? null : min($total, $page * $perPage);
            $paginatorMeta = ['total' => $total, 'per_page' => $perPage, 'current_page' => $page, 'last_page' => $lastPage, 'from' => $from, 'to' => $to];
        } else {
            $paginatorMeta = [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ];
        }

        $numbers = [];
        $callIds = $events->pluck('call_id')->filter()->unique()->values()->all();
        if ($callIds !== []) {
            try {
                $numbers = DB::connection(config('asterisk.connection', 'asterisk'))
                    ->table('cdr')
                    ->where('accountcode', $currentTeam->asterisk_key)
                    ->whereIn('uniqueid', $callIds)
                    ->get(['uniqueid', 'src', 'did'])
                    ->mapWithKeys(fn ($row) => [(string) $row->uniqueid => (string) (($row->src && $row->src !== 's') ? $row->src : ($row->did ?? ''))])
                    ->all();
            } catch (\Throwable) {
                $numbers = [];
            }
        }

        $data = $events
            ->map(fn (QueueEvent $event) => [
                'id' => $event->id ?? 0,
                'occurred_at' => $event->occurred_at?->toIso8601String(),
                'call_id' => $event->call_id,
                'caller' => $numbers[$event->call_id] ?? ($event->meta['caller'] ?? null),
                'queue_name' => $event->queue_name,
                'agent' => $event->agent,
                'agent_name' => $event->agentUser?->name ?? ($event->meta['agent_name'] ?? null),
                'ring_seconds' => $event->data1 !== null && is_numeric($event->data1) ? (int) round(((float) $event->data1) / 1000) : null,
            ])
            ->values()
            ->all();

        return ['data' => $data, ...$paginatorMeta];
    }

    /**
     * Direct queue_log fallback when QueueEvent sync has no rows.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, QueueEvent>
     */
    private function ringNoAnswersFromQueueLog(Team $team, CarbonInterface $start, CarbonInterface $end, array $filters): Collection
    {
        $queueNames = $team->callQueues()->pluck('asterisk_name')->filter()->values()->all();
        if ($queueNames === []) {
            return collect();
        }

        try {
            $rows = DB::connection(config('asterisk.connection', 'asterisk'))->table('queue_log')
                ->whereIn('queuename', $queueNames)
                ->where('event', 'RINGNOANSWER')
                ->whereBetween('time', [$start, $end])
                ->orderByDesc('time')
                ->limit(200)
                ->get();
        } catch (\Throwable) {
            return collect();
        }

        $agentIds = $team->members()
            ->with(['phoneExtensions' => fn ($q) => $q->where('team_id', $team->id)])
            ->get()
            ->flatMap(fn (User $member) => $member->phoneExtensions->pluck('extension')->filter()->map(fn ($ext) => [(string) $ext => $member->id]))
            ->collapse()
            ->all();
        $agentNames = $team->members()->pluck('name', 'users.id')->all();

        $selectedAgentId = isset($filters['agent']) ? (int) $filters['agent'] : null;

        return collect($rows)->map(function ($row) use ($team, $agentIds, $agentNames, $selectedAgentId): ?QueueEvent {
            $agent = (string) ($row->agent ?? '');
            $extension = null;
            if (preg_match('/^PJSIP\/'.preg_quote((string) $team->asterisk_key, '/').'_(\d{2,20})/', $agent, $m) === 1) {
                $extension = $m[1];
            } elseif (preg_match('/\b(\d{2,20})\b/', $agent, $m) === 1) {
                $extension = $m[1];
            }

            $agentUserId = $extension ? ($agentIds[$extension] ?? null) : null;
            if ($selectedAgentId !== null && $agentUserId !== $selectedAgentId) {
                return null;
            }

            $event = new QueueEvent;
            $event->id = 0;
            $event->occurred_at = ! empty($row->time) ? CarbonImmutable::parse((string) $row->time) : null;
            $event->call_id = (string) ($row->callid ?? '') ?: null;
            $event->queue_name = (string) ($row->queuename ?? '') ?: null;
            $event->agent = $agent ?: null;
            $event->agent_user_id = $agentUserId;
            $event->data1 = isset($row->data1) && $row->data1 !== '' ? (string) $row->data1 : null;
            $event->meta = [
                'agent_name' => $agentUserId ? ($agentNames[$agentUserId] ?? null) : null,
            ];

            return $event;
        })->filter()->values();
    }
}
