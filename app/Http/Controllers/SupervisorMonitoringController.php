<?php

namespace App\Http\Controllers;

use App\Http\Requests\StartMonitoringRequest;
use App\Models\Campaign;
use App\Models\CrmRecord;
use App\Models\ShiftAssignment;
use App\Models\Team;
use App\Models\User;
use App\Services\Asterisk\AsteriskAmi;
use App\Services\Asterisk\AsteriskQueueMembers;
use App\Services\Crm\CrmRecordService;
use App\Services\TeamAgents;
use App\Services\Telephony\AgentStates;
use App\Services\Telephony\CallStats;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class SupervisorMonitoringController extends Controller
{
    public function __construct(
        private AsteriskQueueMembers $members,
        private AsteriskAmi $ami,
        private CallStats $callStats,
        private TeamAgents $teamAgents,
        private AgentStates $agentStates,
    ) {}

    public function index(Team $currentTeam): Response
    {
        Gate::authorize('monitorAgents', $currentTeam);

        $snapshot = $this->snapshot($currentTeam);

        return Inertia::render('monitoring/Index', [
            ...$snapshot,
            'amiAvailable' => $snapshot['live'],
        ]);
    }

    public function status(Team $currentTeam): JsonResponse
    {
        Gate::authorize('monitorAgents', $currentTeam);

        $snapshot = $this->snapshot($currentTeam);

        return response()->json($snapshot, $snapshot['live'] ? 200 : 503);
    }

    public function listen(StartMonitoringRequest $request, Team $currentTeam): JsonResponse
    {
        $this->startMonitoring($request, $currentTeam, whisper: false);

        return response()->json(['message' => __('Your phone is being connected to the agent call. Answer the incoming call to listen.')]);
    }

    public function whisper(StartMonitoringRequest $request, Team $currentTeam): JsonResponse
    {
        $this->startMonitoring($request, $currentTeam, whisper: true);

        return response()->json(['message' => __('Your phone is being connected in whisper mode. Answer the incoming call to speak privately to the agent.')]);
    }

    /**
     * Everything the monitoring screen shows, from one consistent read:
     * agents (free / ringing / in call / paused / offline), callers waiting
     * in the team's queues and per-queue counters.
     *
     * @return array{live: bool, agents: list<array<string, mixed>>, agentCallDetails: list<array<string, mixed>>, waiting: list<array<string, mixed>>, queues: list<array<string, mixed>>, summary: array<string, int>}
     */
    private function snapshot(Team $team): array
    {
        $agents = $this->teamAgents->for($team);
        $outboundCampaignQueueIds = Campaign::query()
            ->where('team_id', $team->id)
            ->where('kind', Campaign::KIND_OUTBOUND)
            ->whereNotNull('call_queue_id')
            ->pluck('call_queue_id')
            ->all();

        $teamQueues = $team->callQueues()
            ->when($outboundCampaignQueueIds !== [], fn ($q) => $q->whereNotIn('id', $outboundCampaignQueueIds))
            ->orderBy('name')
            ->get(['name', 'asterisk_name']);
        $queueLabels = $teamQueues->pluck('name', 'asterisk_name')->all();
        $queueNames = $teamQueues->pluck('asterisk_name')->all();

        try {
            $ami = $this->ami->snapshot();
            $updatedAt = (int) ($ami['queues']['updated_at'] ?? 0);
            // The daemon keeps serving its last snapshot while AMI is down: only a fresh one is live.
            $live = $updatedAt > 0
                && now()->getTimestamp() - $updatedAt <= max(5, (int) config('asterisk.ami.snapshot_interval', 2) * 3);
            $channels = $ami['channels'] ?? [];
            $visible = array_fill_keys($queueNames, true);
            $queueState = [
                'entries' => array_values(array_filter(
                    $ami['queues']['entries'] ?? [],
                    fn (array $entry) => isset($visible[$entry['Queue'] ?? '']),
                )),
                'queues' => array_intersect_key($ami['queues']['queues'] ?? [], $visible),
            ];
        } catch (RuntimeException $exception) {
            report($exception);
            $live = false;
            $channels = [];
            $queueState = ['entries' => [], 'queues' => []];
        }

        if (! $live) {
            // Stale or missing call state must not be shown as current.
            $channels = [];
            $queueState = ['entries' => [], 'queues' => []];
        }

        $channels = collect($channels)
            ->filter(fn (array $channel) => isset($channel['Channel']))
            ->groupBy(fn (array $channel) => $this->extensionFromChannel($channel['Channel'], $team->asterisk_key));

        $presence = $this->members->statusesFor($agents, $team);
        $chosen = $this->agentStates->forUsers($agents, $team);
        $lastCalls = $this->lastCallByExtension($team, $agents);

        $agentRows = $agents->map(function (User $agent) use ($channels, $presence, $chosen, $team, $lastCalls) {
            $extension = $agent->phoneExtensionFor($team)->extension;
            $own = $channels->get($extension, collect());
            $up = $own->first(fn (array $channel) => ($channel['ChannelStateDesc'] ?? '') === 'Up');
            $ringing = $up === null && $own->contains(
                fn (array $channel) => in_array($channel['ChannelStateDesc'] ?? '', ['Ring', 'Ringing'], true),
            );
            $queues = $agent->queueNames($team);

            return [
                'id' => $agent->id,
                'name' => $agent->name,
                'email' => $agent->email,
                'extension' => $extension,
                'queue' => $queues[0] ?? '',
                'queues' => $queues,
                'status' => match (true) {
                    $up !== null => 'busy',
                    $ringing => 'ringing',
                    default => $presence[$agent->id] ?? AsteriskQueueMembers::OFFLINE,
                },
                // What the agent chose in the status menu (Non prêt – Déjeuner, Post-appel…) and since when.
                'state' => $chosen[$agent->id]->state->value,
                'stateLabel' => $chosen[$agent->id]->label(),
                'stateSince' => $chosen[$agent->id]->changed_at?->toIso8601String(),
                'call' => $up !== null ? [
                    'channel' => $up['Channel'] ?? null,
                    'state' => $up['ChannelStateDesc'] ?? null,
                    'caller' => $up['CallerIDNum'] ?? null,
                    'duration' => $this->seconds($up['Duration'] ?? null),
                ] : null,
                'lastCallAt' => $lastCalls[$extension]['at'] ?? null,
                'lastCallSecondsAgo' => $lastCalls[$extension]['seconds_ago'] ?? null,
            ];
        })->values();

        $waiting = collect($queueState['entries'])
            ->map(fn (array $entry) => [
                'queue' => $queueLabels[$entry['Queue'] ?? ''] ?? ($entry['Queue'] ?? ''),
                'position' => (int) ($entry['Position'] ?? 0),
                'caller' => $entry['CallerIDNum'] ?? '',
                'name' => $entry['CallerIDName'] ?? '',
                'wait' => (int) ($entry['Wait'] ?? 0),
            ])
            ->sortBy([['queue', 'asc'], ['position', 'asc']])
            ->values();

        $agentsByQueue = $agentRows
            ->flatMap(fn (array $agent) => collect($agent['queues'])->map(fn (string $queue) => ['queue' => $queue, 'agent' => $agent]))
            ->groupBy('queue')
            ->map(fn ($rows) => $rows->pluck('agent')->unique('id')->values());
        $waitingByQueue = $waiting->groupBy('queue');

        $trackServiceLevel = (bool) $team->service_level_enabled;

        $queues = collect($queueNames)->map(function (string $name) use ($agentsByQueue, $waitingByQueue, $queueState, $queueLabels, $trackServiceLevel) {
            $label = $queueLabels[$name] ?? $name;
            $mine = $agentsByQueue->get($label, collect());
            $queued = $waitingByQueue->get($label, collect());
            $params = $queueState['queues'][$name] ?? [];

            return [
                'name' => $label,
                'asterisk_name' => $name,
                'waiting' => $queued->count(),
                'longest_wait' => (int) $queued->max('wait'),
                'free' => $mine->where('status', AsteriskQueueMembers::AVAILABLE)->count(),
                'in_call' => $mine->where('status', 'busy')->count(),
                'paused' => $mine->where('status', AsteriskQueueMembers::PAUSED)->count(),
                'offline' => $mine->where('status', AsteriskQueueMembers::OFFLINE)->count(),
                'completed' => (int) ($params['Completed'] ?? 0),
                'abandoned' => (int) ($params['Abandoned'] ?? 0),
                // Service level: answered-within-threshold / (answered + abandoned).
                // Abandoned calls count against SL.
                'service_level' => $trackServiceLevel && isset($params['ServicelevelPerf']) ? (function () use ($params) {
                    $completed = (int) ($params['Completed'] ?? 0);
                    $abandoned = (int) ($params['Abandoned'] ?? 0);
                    $within = $completed * ((float) $params['ServicelevelPerf']) / 100;
                    $total = $completed + $abandoned;

                    return [
                        'percent' => $total > 0 ? round($within / $total * 100, 1) : null,
                        'threshold' => (int) ($params['ServiceLevel'] ?? 0),
                        'completed' => $completed,
                        'abandoned' => $abandoned,
                    ];
                })() : null,
            ];
        })->values()->all();

        // Whole team: queues weighted by their answered calls.
        $serviceLevel = null;

        if ($trackServiceLevel) {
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
                $serviceLevel = [
                    'target' => (int) $team->service_level_target,
                    'percent' => null,
                ];
            } else {
                $measured = collect($queues)->filter(fn (array $q) => $q['service_level'] !== null && (($q['completed'] ?? 0) + ($q['service_level']['abandoned'] ?? 0)) > 0);
                $total = $measured->sum(fn (array $q) => ($q['completed'] ?? 0) + ($q['service_level']['abandoned'] ?? 0));
                $within = $measured->sum(function (array $q) {
                    $completed = (int) ($q['completed'] ?? 0);
                    $abandoned = (int) ($q['service_level']['abandoned'] ?? 0);
                    $queueTotal = $completed + $abandoned;

                    return $queueTotal > 0 ? (($q['service_level']['percent'] ?? 0) * $queueTotal / 100) : 0;
                });

                $serviceLevel = [
                    'target' => (int) $team->service_level_target,
                    'percent' => $total > 0 ? round($within / $total * 100, 1) : null,
                ];
            }
        }

        $statusCounts = $agentRows->countBy('status');
        $count = fn (string $status) => (int) ($statusCounts[$status] ?? 0);

        $agentCallDetails = [];

        try {
            $todayLegs = $this->callStats->legs($team, now()->startOfDay(), now()->endOfDay());
            $agentCallDetails = $this->callStats->perAgentDetails($todayLegs, $agentRows->map(fn (array $agent) => [
                'id' => $agent['id'],
                'name' => $agent['name'],
                'extension' => $agent['extension'],
            ])->all());
        } catch (\Throwable $exception) {
            report($exception);
        }

        $crmNames = $this->crmNamesForPhones($team, collect($waiting)->pluck('caller')
            ->merge(collect($agentRows->all())->map(fn (array $a) => $a['call']['caller'] ?? null))
            ->filter()
            ->values()
            ->all());

        $waiting = $waiting->map(function (array $entry) use ($crmNames) {
            $entry['crm_name'] = $crmNames[$this->normalizePhone($entry['caller'] ?? '')] ?? null;

            return $entry;
        })->values();

        $agentRows = $agentRows->map(function (array $agent) use ($crmNames) {
            if (is_array($agent['call'] ?? null)) {
                $agent['call']['crm_name'] = $crmNames[$this->normalizePhone($agent['call']['caller'] ?? '')] ?? null;
            }

            return $agent;
        })->values();

        $scheduledNow = ShiftAssignment::query()
            ->where('team_id', $team->id)
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>=', now())
            ->distinct('user_id')
            ->count('user_id');

        return [
            'live' => $live,
            'agents' => $agentRows->all(),
            'agentCallDetails' => $agentCallDetails,
            'waiting' => $waiting->all(),
            'queues' => $queues,
            'serviceLevel' => $serviceLevel,
            'summary' => [
                'agents' => $agentRows->count(),
                'waiting' => $waiting->count(),
                'longest_wait' => (int) $waiting->max('wait'),
                'free' => $count(AsteriskQueueMembers::AVAILABLE),
                'in_call' => $count('busy'),
                'ringing' => $count('ringing'),
                'paused' => $count(AsteriskQueueMembers::PAUSED),
                'offline' => $count(AsteriskQueueMembers::OFFLINE),
                'scheduled_now' => $scheduledNow,
            ],
        ];
    }

    /**
     * "HH:MM:SS" (as reported by CoreShowChannels) to seconds.
     */
    private function seconds(?string $duration): ?int
    {
        if ($duration === null || ! preg_match('/^(\d+):(\d{2}):(\d{2})$/', $duration, $m)) {
            return null;
        }

        return (int) $m[1] * 3600 + (int) $m[2] * 60 + (int) $m[3];
    }

    /**
     * @param  Collection<int, User>  $agents
     * @return array<string, array{at: string, seconds_ago: int}>
     */
    private function lastCallByExtension(Team $team, $agents): array
    {
        $extensions = $agents->map(fn (User $agent) => $agent->phoneExtensionFor($team)?->extension)->filter()->values()->all();

        if ($extensions === []) {
            return [];
        }

        $prefix = 'PJSIP/'.$team->asterisk_key.'_';
        $monitorContext = (string) config('asterisk.ami.monitor_context', 'supervisor-monitor');

        try {
            $rows = $this->members->connection()->table('cdr')
                ->where(function ($q) use ($team, $prefix) {
                    $q->where('accountcode', $team->asterisk_key)
                        ->orWhere('channel', 'like', $prefix.'%')
                        ->orWhere('dstchannel', 'like', $prefix.'%');
                })
                ->where(function ($q) use ($prefix) {
                    $q->where('channel', 'like', $prefix.'%')
                        ->orWhere('dstchannel', 'like', $prefix.'%');
                })
                ->where(function ($q) use ($monitorContext) {
                    $q->whereNull('dcontext')->orWhere('dcontext', '!=', $monitorContext);
                })
                ->where('start', '>=', now()->startOfDay())
                ->orderByDesc('start')
                ->limit(5000)
                ->get(['start', 'duration', 'channel', 'dstchannel']);
        } catch (\Throwable) {
            return [];
        }

        $wanted = array_flip(array_map(strval(...), $extensions));
        $agentChannel = '#^PJSIP/'.preg_quote($team->asterisk_key, '#').'_(\d{2,20})-#';
        $result = [];

        foreach ($rows as $row) {
            foreach ([(string) $row->dstchannel, (string) $row->channel] as $channel) {
                if (preg_match($agentChannel, $channel, $m) !== 1) {
                    continue;
                }

                $ext = $m[1];

                if (! isset($wanted[$ext]) || isset($result[$ext])) {
                    continue;
                }

                $start = Carbon::parse((string) $row->start);
                $duration = max(0, (int) ($row->duration ?? 0));
                $endedAt = $start->copy()->addSeconds($duration);
                $result[$ext] = [
                    'at' => $endedAt->toIso8601String(),
                    'seconds_ago' => max(0, (int) $endedAt->diffInSeconds(now())),
                ];
            }

            if (count($result) === count($wanted)) {
                break;
            }
        }

        return $result;
    }

    private function startMonitoring(StartMonitoringRequest $request, Team $team, bool $whisper): void
    {
        Gate::authorize('monitorAgents', $team);

        $supervisor = $request->user();
        $agent = $this->teamAgents->for($team)->firstWhere('id', $request->agentId());

        abort_if($agent === null, 404);
        abort_if($supervisor->is($agent), 422, __('You cannot monitor your own call.'));

        $supervisorExtension = $supervisor->phoneExtensionFor($team);
        abort_if($supervisorExtension === null, 422, __('A SIP extension is missing for this team.'));

        try {
            $this->ami->startSpy($supervisorExtension->extension, $agent->phoneExtensionFor($team)->extension, $whisper, $team->asterisk_key);
        } catch (RuntimeException $exception) {
            report($exception);
            abort(422, $exception->getMessage());
        }
    }

    private function extensionFromChannel(string $channel, string $asteriskKey): ?string
    {
        if (preg_match('#^PJSIP/'.preg_quote($asteriskKey, '#').'_(\d{2,20})-#', $channel, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * @param  list<string>  $phones
     * @return array<string, string>
     */
    private function crmNamesForPhones(Team $team, array $phones): array
    {
        $normalized = collect($phones)
            ->map(fn ($phone) => $this->normalizePhone($phone))
            ->filter()
            ->unique()
            ->values();

        if ($normalized->isEmpty()) {
            return [];
        }

        return CrmRecord::query()
            ->where('team_id', $team->id)
            ->whereNotNull('primary_phone')
            ->whereIn('primary_phone', $normalized->all())
            ->get(['primary_phone', 'display_name'])
            ->mapWithKeys(fn (CrmRecord $record) => [(string) $record->primary_phone => $record->display_name ?: (string) $record->primary_phone])
            ->all();
    }

    private function normalizePhone(mixed $value): string
    {
        return (string) (app(CrmRecordService::class)->normalizePhone($value) ?? '');
    }
}
