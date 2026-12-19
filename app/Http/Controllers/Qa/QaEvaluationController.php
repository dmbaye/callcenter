<?php

namespace App\Http\Controllers\Qa;

use App\Enums\QaEvaluationStatus;
use App\Enums\TeamPermission;
use App\Events\EvaluationDisputed;
use App\Events\EvaluationFailed;
use App\Events\EvaluationSubmitted;
use App\Http\Controllers\Controller;
use App\Models\CallRecording;
use App\Models\QaEvaluation;
use App\Models\QaScorecard;
use App\Models\Team;
use App\Models\User;
use App\Services\QaScoringService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class QaEvaluationController extends Controller
{
    public function __construct(private QaScoringService $scoring) {}

    public function index(Request $request, Team $currentTeam): Response
    {
        Gate::authorize('viewAny', [QaEvaluation::class, $currentTeam]);

        $user = $request->user();
        $canViewAll = $user->hasTeamPermission($currentTeam, TeamPermission::ViewAllQaEvaluations);

        $filters = [
            'agent_id' => $request->integer('agent_id') ?: null,
            'status' => $request->string('status')->toString() ?: null,
            'date_from' => $request->string('date_from')->toString() ?: null,
            'date_to' => $request->string('date_to')->toString() ?: null,
            'min_duration' => $request->integer('min_duration') ?: null,
            'ungraded' => $request->boolean('ungraded'),
        ];

        $recordings = CallRecording::query()
            ->where('team_id', $currentTeam->id)
            ->when($filters['date_from'], fn ($q) => $q->whereDate('created_at', '>=', $filters['date_from']))
            ->when($filters['date_to'], fn ($q) => $q->whereDate('created_at', '<=', $filters['date_to']))
            ->when($filters['min_duration'], fn ($q) => $q->where('duration', '>=', $filters['min_duration']))
            ->latest('created_at')
            ->limit(100)
            ->get();

        $evaluationsQuery = QaEvaluation::query()
            ->where('team_id', $currentTeam->id)
            ->with(['agent:id,name', 'evaluator:id,name', 'scorecard:id,name,pass_threshold'])
            ->when(! $canViewAll, fn ($q) => $q->where('agent_id', $user->id))
            ->when($filters['agent_id'] && $canViewAll, fn ($q) => $q->where('agent_id', $filters['agent_id']))
            ->when($filters['status'], fn ($q) => $q->where('status', $filters['status']))
            ->latest('updated_at');

        $evaluations = $evaluationsQuery->limit(200)->get();

        $evaluationByRecording = $evaluations->filter(fn ($e) => $e->call_recording_id !== null)->unique('call_recording_id')->keyBy('call_recording_id');
        $agentsByExtension = $this->agentsByExtension($currentTeam);
        $recordingAgents = $this->recordingAgents($currentTeam, $recordings, $agentsByExtension);

        $queue = $recordings->map(function (CallRecording $recording) use ($evaluationByRecording, $recordingAgents) {
            $evaluation = $evaluationByRecording->get($recording->id);
            $agent = $recordingAgents[$recording->id] ?? null;

            return [
                'id' => $recording->id,
                'uniqueid' => $recording->uniqueid,
                'linkedid' => $recording->linkedid,
                'duration' => $recording->duration,
                'size' => $recording->size,
                'created_at' => $recording->created_at?->toIso8601String(),
                'agent' => $agent,
                'evaluation' => $evaluation ? $this->evaluationSummary($evaluation) : null,
            ];
        })->filter(function (array $row) use ($filters, $canViewAll, $user) {
            if (! $canViewAll) {
                $agentId = $row['agent']['id'] ?? $row['evaluation']['agent']['id'] ?? null;
                if ((int) $agentId !== (int) $user->id) {
                    return false;
                }
            }

            if ($filters['ungraded']) {
                return $row['evaluation'] === null;
            }

            return true;
        })->values();

        $agents = User::query()
            ->whereHas('teams', fn ($q) => $q->where('teams.id', $currentTeam->id))
            ->orderBy('name')
            ->get(['id', 'name']);

        $scorecards = QaScorecard::query()
            ->where('team_id', $currentTeam->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'version', 'pass_threshold']);

        return Inertia::render('qa/Evaluations', [
            'queue' => $queue,
            'evaluations' => $evaluations->map(fn (QaEvaluation $evaluation) => $this->evaluationSummary($evaluation))->values(),
            'agents' => $agents,
            'scorecards' => $scorecards,
            'filters' => $filters,
            'canCreate' => $user->hasTeamPermission($currentTeam, TeamPermission::CreateQaEvaluations),
            'canViewAll' => $canViewAll,
            'canManageScorecards' => $user->hasTeamPermission($currentTeam, TeamPermission::ManageQaScorecards),
        ]);
    }

    public function store(Request $request, Team $currentTeam): RedirectResponse
    {
        Gate::authorize('create', [QaEvaluation::class, $currentTeam]);

        $data = $request->validate([
            'call_recording_id' => ['required', 'integer', 'exists:call_recordings,id'],
            'scorecard_id' => ['required', 'uuid', 'exists:qa_scorecards,id'],
            'agent_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $recording = CallRecording::query()->where('team_id', $currentTeam->id)->findOrFail($data['call_recording_id']);
        $scorecard = QaScorecard::query()->where('team_id', $currentTeam->id)->findOrFail($data['scorecard_id']);
        $agent = User::query()->whereHas('teams', fn ($q) => $q->where('teams.id', $currentTeam->id))->findOrFail($data['agent_id']);

        $evaluation = QaEvaluation::query()
            ->where('team_id', $currentTeam->id)
            ->where('call_recording_id', $recording->id)
            ->where('scorecard_id', $scorecard->id)
            ->where('agent_id', $agent->id)
            ->where('status', QaEvaluationStatus::Draft)
            ->latest('updated_at')
            ->first();

        if (! $evaluation) {
            $evaluation = QaEvaluation::query()->create([
                'team_id' => $currentTeam->id,
                'call_recording_id' => $recording->id,
                'scorecard_id' => $scorecard->id,
                'agent_id' => $agent->id,
                'call_uniqueid' => $recording->uniqueid,
                'call_linkedid' => $recording->linkedid,
                'evaluator_id' => $request->user()->id,
                'status' => QaEvaluationStatus::Draft,
            ]);
        }

        return redirect()->route('qa.evaluations.show', [$currentTeam->slug, $evaluation->id]);
    }

    public function show(Request $request, Team $currentTeam, QaEvaluation $evaluation): Response
    {
        $this->assertTeam($currentTeam, $evaluation);
        Gate::authorize('view', $evaluation);

        $evaluation->load([
            'agent:id,name',
            'evaluator:id,name',
            'callRecording',
            'scorecard.topics.criteria',
            'items',
        ]);

        $items = $evaluation->items->keyBy('criterion_id');

        $payload = [
            'id' => $evaluation->id,
            'status' => $evaluation->status->value,
            'status_label' => $evaluation->status->label(),
            'total_score' => $evaluation->total_score !== null ? (float) $evaluation->total_score : null,
            'passed' => $evaluation->passed,
            'auto_failed' => $evaluation->auto_failed,
            'general_notes' => $evaluation->general_notes,
            'dispute_reason' => $evaluation->dispute_reason,
            'submitted_at' => $evaluation->submitted_at?->toIso8601String(),
            'acknowledged_at' => $evaluation->acknowledged_at?->toIso8601String(),
            'agent' => $evaluation->agent ? ['id' => $evaluation->agent->id, 'name' => $evaluation->agent->name] : null,
            'evaluator' => $evaluation->evaluator ? ['id' => $evaluation->evaluator->id, 'name' => $evaluation->evaluator->name] : null,
            'call_recording' => $evaluation->callRecording ? [
                'id' => $evaluation->callRecording->id,
                'uniqueid' => $evaluation->callRecording->uniqueid,
                'duration' => $evaluation->callRecording->duration,
                'audio_url' => route('qa.audio.show', [$currentTeam->slug, $evaluation->id]),
            ] : null,
            'scorecard' => [
                'id' => $evaluation->scorecard->id,
                'name' => $evaluation->scorecard->name,
                'pass_threshold' => (float) $evaluation->scorecard->pass_threshold,
                'topics' => $evaluation->scorecard->topics->map(fn ($topic) => [
                    'id' => $topic->id,
                    'name' => $topic->name,
                    'description' => $topic->description,
                    'weight_percent' => (float) $topic->weight_percent,
                    'criteria' => $topic->criteria->map(fn ($criterion) => [
                        'id' => $criterion->id,
                        'label' => $criterion->label,
                        'help_text' => $criterion->help_text,
                        'type' => $criterion->type->value,
                        'options_json' => $criterion->options_json ?? [],
                        'max_points' => (float) $criterion->max_points,
                        'is_auto_fail' => $criterion->is_auto_fail,
                    ])->values(),
                ])->values(),
            ],
            'items' => $evaluation->scorecard->topics->flatMap(fn ($topic) => $topic->criteria)->map(function ($criterion) use ($items) {
                $item = $items->get($criterion->id);

                return [
                    'criterion_id' => $criterion->id,
                    'score_value' => $item?->score_value !== null ? (float) $item->score_value : null,
                    'selected_option' => $item?->selected_option,
                    'comment' => $item?->comment,
                    'audio_timestamp_start' => $item?->audio_timestamp_start,
                    'audio_timestamp_end' => $item?->audio_timestamp_end,
                ];
            })->values(),
        ];

        $canManage = $request->user()->hasTeamPermission($currentTeam, TeamPermission::CreateQaEvaluations);

        return Inertia::render($canManage ? 'qa/EvaluationShow' : 'qa/EvaluationDetail', [
            'evaluation' => $payload,
            'canManage' => $canManage,
            'canAcknowledge' => $request->user()->id === $evaluation->agent_id,
        ]);
    }

    public function update(Request $request, Team $currentTeam, QaEvaluation $evaluation): RedirectResponse
    {
        $this->assertTeam($currentTeam, $evaluation);
        Gate::authorize('update', $evaluation);

        abort_if($evaluation->status !== QaEvaluationStatus::Draft, 422, __('Only draft evaluations can be edited.'));

        $data = $request->validate([
            'items' => ['required', 'array'],
            'items.*.score_value' => ['nullable', 'numeric'],
            'items.*.selected_option' => ['nullable', 'string', 'max:255'],
            'items.*.comment' => ['nullable', 'string', 'max:5000'],
            'items.*.audio_timestamp_start' => ['nullable', 'integer', 'min:0'],
            'items.*.audio_timestamp_end' => ['nullable', 'integer', 'min:0'],
            'general_notes' => ['nullable', 'string', 'max:10000'],
            'submit_evaluation' => ['sometimes', 'boolean'],
        ]);

        $submit = (bool) ($data['submit_evaluation'] ?? false);
        $scorecard = $evaluation->scorecard()->with('topics.criteria')->firstOrFail();
        $result = $this->scoring->calculate($scorecard, $data['items'], $submit);

        $evaluation->fill([
            'general_notes' => $data['general_notes'] ?? null,
            'total_score' => $result['total_score'],
            'passed' => $result['passed'],
            'auto_failed' => $result['auto_failed'],
            'status' => $submit ? QaEvaluationStatus::Submitted : QaEvaluationStatus::Draft,
            'submitted_at' => $submit ? ($evaluation->submitted_at ?? now()) : $evaluation->submitted_at,
        ]);

        if ($submit && $evaluation->failed_notified_at !== null && ! $evaluation->isFailedNotation()) {
            // A previously-failed draft should not leak old notification state.
            $evaluation->failed_notified_at = null;
        }

        $evaluation->save();
        $this->scoring->syncItems($evaluation, $result['items']);

        if ($submit) {
            event(new EvaluationSubmitted($evaluation, $this->failureReasons($evaluation)));
            if ($evaluation->isFailedNotation()) {
                event(new EvaluationFailed($evaluation, $this->failureReasons($evaluation)));
            }
        }

        return back()->with('success', $submit ? __('Evaluation submitted.') : __('Draft saved.'));
    }

    public function acknowledge(Request $request, Team $currentTeam, QaEvaluation $evaluation): RedirectResponse
    {
        $this->assertTeam($currentTeam, $evaluation);
        Gate::authorize('acknowledge', $evaluation);
        abort_unless($evaluation->status === QaEvaluationStatus::Submitted, 422);

        $evaluation->update([
            'status' => QaEvaluationStatus::Acknowledged,
            'acknowledged_at' => now(),
        ]);

        return back()->with('success', __('Evaluation acknowledged.'));
    }

    public function dispute(Request $request, Team $currentTeam, QaEvaluation $evaluation): RedirectResponse
    {
        $this->assertTeam($currentTeam, $evaluation);
        Gate::authorize('dispute', $evaluation);
        abort_unless(in_array($evaluation->status, [QaEvaluationStatus::Submitted, QaEvaluationStatus::Acknowledged], true), 422);

        $data = $request->validate(['dispute_reason' => ['required', 'string', 'max:5000']]);
        $evaluation->update([
            'status' => QaEvaluationStatus::Disputed,
            'dispute_reason' => $data['dispute_reason'],
        ]);

        event(new EvaluationDisputed($evaluation));

        return back()->with('success', __('Dispute submitted.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function evaluationSummary(QaEvaluation $evaluation): array
    {
        return [
            'id' => $evaluation->id,
            'call_recording_id' => $evaluation->call_recording_id,
            'status' => $evaluation->status->value,
            'status_label' => $evaluation->status->label(),
            'total_score' => $evaluation->total_score !== null ? (float) $evaluation->total_score : null,
            'passed' => $evaluation->passed,
            'auto_failed' => $evaluation->auto_failed,
            'agent' => $evaluation->agent ? ['id' => $evaluation->agent->id, 'name' => $evaluation->agent->name] : null,
            'evaluator' => $evaluation->evaluator ? ['id' => $evaluation->evaluator->id, 'name' => $evaluation->evaluator->name] : null,
            'scorecard' => $evaluation->scorecard ? ['id' => $evaluation->scorecard->id, 'name' => $evaluation->scorecard->name] : null,
            'updated_at' => $evaluation->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return list<string>
     */
    private function failureReasons(QaEvaluation $evaluation): array
    {
        $reasons = [];
        if ($evaluation->auto_failed) {
            $reasons[] = 'auto_fail';
        }
        if ($evaluation->passed === false) {
            $reasons[] = 'below_threshold';
        }

        return $reasons;
    }

    /**
     * @return array<string, array{id:int,name:string}>
     */
    private function agentsByExtension(Team $team): array
    {
        $users = $team->members()->with('phoneExtensions')->get();

        $map = [];
        foreach ($users as $user) {
            $extension = $user->phoneExtensionFor($team)?->extension;
            if ($extension) {
                $map[(string) $extension] = ['id' => $user->id, 'name' => $user->name];
            }
        }

        return $map;
    }

    /**
     * @param  Collection<int, CallRecording>  $recordings
     * @param  array<string, array{id:int,name:string}>  $agentsByExtension
     * @return array<int, array{id:int,name:string}|null>
     */
    private function recordingAgents(Team $team, $recordings, array $agentsByExtension): array
    {
        if ($recordings->isEmpty() || $agentsByExtension === []) {
            return [];
        }

        $ids = $recordings->pluck('uniqueid')->merge($recordings->pluck('linkedid'))->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $connection = config('asterisk.connection', 'asterisk');

        try {
            $rows = DB::connection($connection)
                ->table('cdr')
                ->where('accountcode', $team->asterisk_key)
                ->where(fn ($q) => $q->whereIn('uniqueid', $ids)->orWhereIn('linkedid', $ids))
                ->get(['uniqueid', 'linkedid', 'channel', 'dstchannel']);
        } catch (\Throwable) {
            return [];
        }

        $byId = [];
        foreach ($rows as $row) {
            foreach ([(string) $row->uniqueid, (string) $row->linkedid] as $id) {
                if ($id !== '') {
                    $byId[$id][] = $row;
                }
            }
        }

        $result = [];
        $keyPrefix = 'PJSIP/'.$team->asterisk_key.'_';

        foreach ($recordings as $recording) {
            $matches = array_merge($byId[(string) $recording->uniqueid] ?? [], $byId[(string) $recording->linkedid] ?? []);
            $agent = null;
            foreach ($matches as $row) {
                foreach ([(string) $row->channel, (string) $row->dstchannel] as $channel) {
                    if (! str_starts_with($channel, $keyPrefix)) {
                        continue;
                    }
                    $rest = substr($channel, strlen($keyPrefix));
                    $extension = preg_replace('/-.*$/', '', $rest);
                    if ($extension && isset($agentsByExtension[(string) $extension])) {
                        $agent = $agentsByExtension[(string) $extension];
                        break 2;
                    }
                }
            }
            $result[$recording->id] = $agent;
        }

        return $result;
    }

    private function assertTeam(Team $currentTeam, QaEvaluation $evaluation): void
    {
        abort_unless($evaluation->team_id === $currentTeam->id, 404);
    }
}
