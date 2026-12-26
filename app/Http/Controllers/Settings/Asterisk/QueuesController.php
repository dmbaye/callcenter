<?php

namespace App\Http\Controllers\Settings\Asterisk;

use App\Data\Plan;
use App\Enums\RouteDestination;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\QueueAgentsRequest;
use App\Http\Requests\Settings\QueueIdRequest;
use App\Http\Requests\Settings\QueueRequest;
use App\Http\Requests\Settings\QueueServiceLevelRequest;
use App\Models\CallQueue;
use App\Models\Campaign;
use App\Models\QueueClosure;
use App\Models\QueueHour;
use App\Models\User;
use App\Services\Asterisk\AsteriskDialplan;
use App\Services\Asterisk\AsteriskQueueMembers;
use App\Services\Asterisk\AsteriskQueues;
use App\Services\PlanLimits;
use App\Services\TeamAgents;
use App\Services\TeamHoldMusic;
use App\Services\Telephony\NumberPool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Everything about a queue, on one page: Asterisk settings, agents,
 * wait limit / overflow / callback, announcements and survey. Opening
 * hours and closure days are in QueueScheduleController.
 */
class QueuesController extends Controller
{
    use AuthorizesAsteriskSettings, ValidatesDestinations;

    /** Asterisk queue strategies offered in the form. */
    public const STRATEGIES = [
        'ringall',
        'roundrobin',
        'leastrecent',
        'fewestcalls',
        'random',
        'rrmemory',
        'linear',
        'wrandom',
    ];

    /** Routing options stored on call_queues (they shape the generated dialplan). */
    private const ROUTING_FIELDS = [
        'max_wait', 'overflow_type', 'overflow_target', 'callback_offer', 'survey_enabled', 'emergency_closed', 'emergency_sound', 'closed_sound',
        'record_calls', 'recording_notice', 'recording_notice_sound',
        'survey_prompt_sound', 'survey_thanks_sound',
    ];

    private const SOUND = ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_\/.-]+$/'];

    public function index(Request $request, AsteriskQueues $queues, TeamAgents $agents): Response
    {
        $team = $this->authorizedTeam($request);
        $asterisk = collect(rescue(fn () => $queues->all($team), [], false))->keyBy('id');

        $outboundCampaignQueueIds = Campaign::query()->where('team_id', $team->id)
            ->where('kind', Campaign::KIND_OUTBOUND)
            ->whereNotNull('call_queue_id')
            ->pluck('call_queue_id')
            ->all();

        return Inertia::render('settings/asterisk/Queues', [
            'queues' => $team->callQueues()
                ->with(['hours', 'closures', 'members:users.id'])
                ->when($outboundCampaignQueueIds !== [], fn ($q) => $q->whereNotIn('id', $outboundCampaignQueueIds))
                ->orderBy('name')
                ->get()
                ->map(fn (CallQueue $queue) => [
                    ...array_intersect_key((array) ($asterisk[$queue->id] ?? []), array_flip(AsteriskQueues::EDITABLE)),
                    'id' => $queue->id,
                    'name' => $queue->name,
                    'asterisk_name' => $queue->asterisk_name,
                    'campaign' => false,
                    'max_wait' => $queue->max_wait,
                    'overflow_type' => $queue->overflow_type,
                    'overflow_target' => $queue->overflow_target,
                    'callback_offer' => $queue->callback_offer,
                    'survey_enabled' => $queue->survey_enabled,
                    'emergency_closed' => $queue->emergency_closed,
                    'emergency_sound' => $queue->emergency_sound,
                    'closed_sound' => $queue->closed_sound,
                    'record_calls' => $queue->record_calls,
                    'recording_notice' => $queue->recording_notice,
                    'recording_notice_sound' => $queue->recording_notice_sound,
                    'agents' => $queue->members->mapWithKeys(fn (User $user) => [$user->id => (int) $user->pivot->penalty]),
                    'hours' => $queue->hours->sortBy('weekday')->map(fn (QueueHour $hour) => [
                        'weekday' => $hour->weekday,
                        'opens_at' => substr((string) $hour->opens_at, 0, 5),
                        'closes_at' => substr((string) $hour->closes_at, 0, 5),
                    ])->values(),
                    'closures' => $queue->closures
                        ->filter(fn (QueueClosure $closure) => $closure->date->gte(now()->startOfDay()))
                        ->map(fn (QueueClosure $closure) => ['id' => $closure->id, 'date' => $closure->date->toDateString(), 'label' => $closure->label])
                        ->values(),
                ])->values(),
            'agents' => $agents->members($team)->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'extension' => $user->phoneExtensionFor($team)?->extension,
            ])->values(),
            'ivrMenus' => $team->ivrMenus()->orderBy('name')->get(['id', 'name']),
            'strategies' => self::STRATEGIES,
            'destinations' => RouteDestination::options(),
            'sounds' => config('asterisk.inbound.sounds'),
            'closedSound' => config('asterisk.dialplan.closed_sound'),
            'serviceLevel' => [
                'enabled' => $team->service_level_enabled,
                'target' => $team->service_level_target,
            ],
            // The team's own hold music, once it uploaded some (Musique d'attente).
            'holdMusicClass' => $team->holdMusicTracks()->exists() ? 'moh_'.$team->asterisk_key : null,
            'tenantAudios' => $team->audioFiles()->whereIn('kind', ['moh', 'ivr', 'announcement', 'general', 'closed', 'holiday'])->get(['id', 'name', 'kind', 'asterisk_sound'])->map(fn ($f) => [
                'id' => $f->id,
                'name' => $f->name,
                'kind' => $f->kind,
                'asterisk_sound' => $f->asterisk_sound,
                'class_name' => $f->mohClassName(),
            ])->values(),
            // Call recording is a Pro / Entreprise feature.
            'recording' => [
                'allowed' => $team->plan()->allows('call_recording'),
                'days' => (int) ($team->plan()->limits['recording_days'] ?? 0),
            ],
        ]);
    }

    public function store(QueueRequest $request, AsteriskQueues $queues, PlanLimits $limits, NumberPool $numbers): RedirectResponse
    {
        $team = $this->authorizedTeam($request);
        $data = $request->payload();

        $limits->ensureCanAddQueue($team);

        if ($team->callQueues()->where('name', $data['name'])->exists()) {
            throw ValidationException::withMessages([
                'name' => __('A queue with this name already exists.'),
            ]);
        }

        $queue = $queues->create($team, $data);

        // First queue: the team gets its number from the pool, ringing this queue.
        try {
            $numbers->ensureFor($team);
            $numbers->routeUnrouted($team, $queue);
        } catch (\Throwable $exception) {
            report($exception);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Queue created.')]);

        return back();
    }

    /**
     * One save for every queue setting. Only the fields sent are changed,
     * so each tab of the page can save its own part.
     */
    public function update(QueueRequest $request, AsteriskQueues $queues, AsteriskDialplan $dialplan, TeamHoldMusic $music): RedirectResponse
    {
        $team = $this->authorizedTeam($request);
        $data = $request->payload();

        abort_unless(isset($data['id']), 404);

        if (($data['record_calls'] ?? false) && ! $team->plan()->allows('call_recording')) {
            throw ValidationException::withMessages([
                'record_calls' => __('Call recording is included in the :plans plans.', ['plans' => Plan::namesWith('call_recording')]),
            ]);
        }

        $queue = $team->callQueues()->findOrFail((int) $data['id']);
        $queue->setRelation('team', $team);

        try {
            $queues->update($team, $queue->id, $data);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['name' => $exception->getMessage()]);
        }

        // update() skips empty values; write the sent ones as given so a setting can be cleared.
        $queues->setColumns($queue, array_intersect_key($data, array_flip(AsteriskQueues::EDITABLE)));

        $this->syncTenantAudioMoh($team, $data['musiconhold'] ?? null, $music);

        $routing = array_intersect_key($data, array_flip(self::ROUTING_FIELDS));

        if ($routing !== []) {
            if (array_key_exists('overflow_type', $routing)) {
                $routing['overflow_target'] = $this->destinationTarget($team, $routing['overflow_type'], $routing['overflow_target'] ?? null, 'overflow_target');

                if ($routing['overflow_type'] === RouteDestination::Queue->value && (int) $routing['overflow_target'] === $queue->id) {
                    throw ValidationException::withMessages(['overflow_target' => __('A queue cannot overflow to itself.')]);
                }
            }

            $queue->update($routing);
        }

        $dialplan->syncTeamRouting($team);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Queue settings saved.')]);

        return back();
    }

    /** Who answers the queue, and at which level (0 = primary, 1 = backup, 2 = last resort). */
    public function agents(QueueAgentsRequest $request, CallQueue $queue, AsteriskQueueMembers $members): RedirectResponse
    {
        $team = $this->authorizedTeam($request);
        abort_unless($queue->team_id === $team->id, 404);

        $agents = $request->agents();
        $ids = array_map('intval', array_keys($agents));
        $valid = $team->members()->whereIn('users.id', $ids)->pluck('users.id')->all();

        if (count($valid) !== count($ids)) {
            throw ValidationException::withMessages(['agents' => __('Only members of the team can answer its queues.')]);
        }

        $queue->setRelation('team', $team);
        $members->syncQueueAgents($queue, $agents);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Queue agents saved.')]);

        return back();
    }

    public function destroy(QueueIdRequest $request, AsteriskQueues $queues, AsteriskDialplan $dialplan): RedirectResponse
    {
        $team = $this->authorizedTeam($request);
        $campaigns = Campaign::query()->where('team_id', $team->id)->where('call_queue_id', $request->queueId());

        if ((clone $campaigns)->where('kind', Campaign::KIND_OUTBOUND)->exists()) {
            throw ValidationException::withMessages(['name' => __('This queue belongs to a campaign: delete the campaign instead.')]);
        }

        // The queue's callback list goes with it.
        (clone $campaigns)->where('kind', Campaign::KIND_CALLBACK)->delete();

        $queues->delete($team, $request->queueId());

        // Overflows, IVR options and numbers pointing at it now hang up cleanly.
        $dialplan->syncTeamRouting($team);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Queue deleted.')]);

        return back();
    }

    /** Turn service level tracking on or off for the team, with its target. */
    public function serviceLevel(QueueServiceLevelRequest $request, AsteriskQueues $queues): RedirectResponse
    {
        $team = $this->authorizedTeam($request);
        $data = $request->validated();

        $team->update([
            'service_level_enabled' => $data['enabled'],
            'service_level_target' => $data['target'],
        ]);

        if ($data['enabled']) {
            rescue(fn () => $queues->ensureServiceLevelThreshold($team), report: true);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Service level settings saved.')]);

        return back();
    }

    private function syncTenantAudioMoh($team, mixed $musiconhold, TeamHoldMusic $music): void
    {
        if (! is_string($musiconhold) || ! preg_match('/^taudio_(\d+)$/', $musiconhold, $m)) {
            return;
        }

        $audio = $team->audioFiles()->whereKey((int) $m[1])->first();
        if (! $audio) {
            throw ValidationException::withMessages(['musiconhold' => __('Fichier audio introuvable.')]);
        }

        $music->syncAudioFile($audio);
    }
}
