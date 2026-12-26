<?php

namespace App\Services\Qa;

use App\Enums\QaEvaluationStatus;
use App\Enums\TeamPermission;
use App\Events\EvaluationDisputed;
use App\Events\EvaluationFailed;
use App\Events\EvaluationSubmitted;
use App\Models\CallRecording;
use App\Models\QaEvaluation;
use App\Models\QaScorecard;
use App\Models\Team;
use App\Models\User;
use App\Services\QaScoringService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QaEvaluationService
{
    public function __construct(
        private QaScoringService $scoring,
    ) {}

    /**
     * @return array{filters: array<string, mixed>, queue: Collection<int, array<string, mixed>>, evaluations: Collection<int, array<string, mixed>>, agents: Collection<int, User>, scorecards: Collection<int, QaScorecard>, canViewAll: bool}
     */
    public function indexData(
        Request $request,
        Team $team,
    ): array {
        $user = $request->user();
        $canViewAll = $user->hasTeamPermission($team, TeamPermission::ViewAllQaEvaluations);

        $filters = [
            'agent_id' => $request->integer('agent_id') ?: null,
            'status' => $request->string('status')->toString() ?: null,
            'direction' => $request->string('direction')->toString() ?: null,
            'date_from' => $request->string('date_from')->toString() ?: null,
            'date_to' => $request->string('date_to')->toString() ?: null,
            'min_duration' => $request->integer('min_duration') ?: null,
            'ungraded' => $request->boolean('ungraded'),
        ];

        $recordings = CallRecording::query()
            ->where('team_id', $team->id)
            ->when($filters['date_from'], fn ($q) => $q->whereDate('created_at', '>=', $filters['date_from']))
            ->when($filters['date_to'], fn ($q) => $q->whereDate('created_at', '<=', $filters['date_to']))
            ->when($filters['min_duration'], fn ($q) => $q->where('duration', '>=', $filters['min_duration']))
            ->latest('created_at')
            ->limit(100)
            ->get();

        $evaluations = QaEvaluation::query()
            ->where('team_id', $team->id)
            ->with(['agent:id,name', 'evaluator:id,name', 'scorecard:id,name,pass_threshold'])
            ->when(! $canViewAll, fn ($q) => $q->where('agent_id', $user->id))
            ->when($filters['agent_id'] && $canViewAll, fn ($q) => $q->where('agent_id', $filters['agent_id']))
            ->when($filters['status'], fn ($q) => $q->where('status', $filters['status']))
            ->latest('updated_at')
            ->limit(200)
            ->get();

        $evaluationByRecording = $evaluations->filter(fn ($e) => $e->call_recording_id !== null)->unique('call_recording_id')->keyBy('call_recording_id');
        $agentsByExtension = $this->agentsByExtension($team);
        $recordingAgents = $this->recordingAgents($team, $recordings, $agentsByExtension);
        $recordingDirections = $this->recordingDirections($team, $recordings);

        $queue = $recordings->map(function (CallRecording $recording) use ($evaluationByRecording, $recordingAgents, $recordingDirections) {
            $evaluation = $evaluationByRecording->get($recording->id);

            return [
                'id' => $recording->id,
                'uniqueid' => $recording->uniqueid,
                'linkedid' => $recording->linkedid,
                'duration' => $recording->duration,
                'size' => $recording->size,
                'direction' => $recordingDirections[$recording->id] ?? null,
                'created_at' => $recording->created_at?->toIso8601String(),
                'agent' => $recordingAgents[$recording->id] ?? null,
                'evaluation' => $evaluation ? $this->summary($evaluation) : null,
            ];
        })->filter(function (array $row) use ($filters, $canViewAll, $user) {
            if (! $canViewAll) {
                $agentId = $row['agent']['id'] ?? $row['evaluation']['agent']['id'] ?? null;
                if ((int) $agentId !== (int) $user->id) {
                    return false;
                }
            }

            if ($filters['direction'] && ($row['direction'] ?? null) !== $filters['direction']) {
                return false;
            }

            if ($filters['ungraded']) {
                return $row['evaluation'] === null;
            }

            return true;
        })->values();

        $perPage = in_array((int) $request->integer('per_page', 10), [10, 15, 25, 50], true) ? (int) $request->integer('per_page', 10) : 10;
        $page = max(1, (int) $request->integer('page', 1));
        $queuePaginator = new LengthAwarePaginator(
            $queue->forPage($page, $perPage)->values(),
            $queue->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return [
            'filters' => $filters,
            'queue' => $queuePaginator,
            'queueAll' => $queue,
            'evaluations' => $evaluations->map(fn (QaEvaluation $evaluation) => $this->summary($evaluation))->values(),
            'agents' => User::query()->whereHas('teams', fn ($q) => $q->where('teams.id', $team->id))->orderBy('name')->get(['id', 'name']),
            'scorecards' => QaScorecard::query()->where('team_id', $team->id)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'version', 'pass_threshold']),
            'canViewAll' => $canViewAll,
        ];
    }

    public function createEvaluation(
        Team $team,
        User $evaluator,
        array $data,
    ): QaEvaluation {
        $recording = CallRecording::query()
            ->where('team_id', $team->id)
            ->findOrFail($data['call_recording_id']);
        $scorecard = QaScorecard::query()
            ->where('team_id', $team->id)
            ->findOrFail($data['scorecard_id']);
        $agent = User::query()
            ->whereHas('teams', fn ($q) => $q->where('teams.id', $team->id))
            ->findOrFail($data['agent_id']);

        $evaluation = QaEvaluation::query()
            ->where('team_id', $team->id)
            ->where('call_recording_id', $recording->id)
            ->where('scorecard_id', $scorecard->id)
            ->where('agent_id', $agent->id)
            ->where('status', QaEvaluationStatus::Draft)
            ->latest('updated_at')
            ->first();

        if (! $evaluation) {
            $evaluation = new QaEvaluation([
                'team_id' => $team->id,
                'call_recording_id' => $recording->id,
            ]);
        }

        $evaluation->fill([
            'call_uniqueid' => $recording->uniqueid,
            'call_linkedid' => $recording->linkedid,
            'agent_id' => $agent->id,
            'evaluator_id' => $evaluator->id,
            'scorecard_id' => $scorecard->id,
            'status' => QaEvaluationStatus::Draft,
        ])->save();

        return $evaluation;
    }

    /**
     * @return array<string, mixed>
     */
    public function showPayload(
        QaEvaluation $evaluation,
        Team $team,
    ): array {
        $evaluation->load(['agent:id,name', 'evaluator:id,name', 'callRecording', 'scorecard.topics.criteria', 'items']);
        $items = $evaluation->items->keyBy('criterion_id');

        return [
            'id' => $evaluation->id,
            'status' => $evaluation->status->value,
            'status_label' => $evaluation->status->label(),
            'total_score' => $evaluation->total_score !== null
                ? (float) $evaluation->total_score
                : null,
            'passed' => $evaluation->passed,
            'auto_failed' => $evaluation->auto_failed,
            'general_notes' => $evaluation->general_notes,
            'dispute_reason' => $evaluation->dispute_reason,
            'submitted_at' => $evaluation->submitted_at?->toIso8601String(),
            'acknowledged_at' => $evaluation->acknowledged_at?->toIso8601String(),
            'agent' => $evaluation->agent
                ? ['id' => $evaluation->agent->id, 'name' => $evaluation->agent->name]
                : null,
            'evaluator' => $evaluation->evaluator
                ? ['id' => $evaluation->evaluator->id, 'name' => $evaluation->evaluator->name]
                : null,
            'call_recording' => $evaluation->callRecording ? [
                'id' => $evaluation->callRecording->id,
                'uniqueid' => $evaluation->callRecording->uniqueid,
                'duration' => $evaluation->callRecording->duration,
                'direction' => $this->recordingDirections($team, collect([$evaluation->callRecording]))[$evaluation->callRecording->id] ?? null,
                'audio_url' => route('qa.audio.show', [$team->slug, $evaluation->id]),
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
    }

    public function updateEvaluation(
        QaEvaluation $evaluation,
        array $data,
    ): QaEvaluation {
        if ($evaluation->status !== QaEvaluationStatus::Draft) {
            throw ValidationException::withMessages([
                'evaluation' => __('Only draft evaluations can be edited.'),
            ]);
        }

        $submit = (bool) ($data['submit_evaluation'] ?? false);

        $this->scoring->score($evaluation, $data['items'] ?? [], $data['general_notes'] ?? null, $submit);

        if ($submit) {
            event(new EvaluationSubmitted($evaluation->fresh()));
            if ($evaluation->fresh()->isFailedNotation()) {
                event(new EvaluationFailed($evaluation->fresh()));
            }
        }

        return $evaluation->fresh();
    }

    public function acknowledge(QaEvaluation $evaluation): void
    {
        if ($evaluation->status === QaEvaluationStatus::Submitted) {
            $evaluation->forceFill([
                'status' => QaEvaluationStatus::Acknowledged,
                'acknowledged_at' => now(),
            ])->save();
        }
    }

    public function dispute(
        QaEvaluation $evaluation,
        string $reason,
    ): void {
        $evaluation->forceFill([
            'status' => QaEvaluationStatus::Disputed,
            'dispute_reason' => $reason,
        ])->save();

        event(new EvaluationDisputed($evaluation->fresh()));
    }

    public function assertTeam(
        Team $team,
        QaEvaluation $evaluation,
    ): void {
        abort_unless($evaluation->team_id === $team->id, 404);
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(QaEvaluation $evaluation): array
    {
        return [
            'id' => $evaluation->id,
            'call_recording_id' => $evaluation->call_recording_id,
            'status' => $evaluation->status->value,
            'status_label' => $evaluation->status->label(),
            'total_score' => $evaluation->total_score !== null
                ? (float) $evaluation->total_score
                : null,
            'passed' => $evaluation->passed,
            'auto_failed' => $evaluation->auto_failed,
            'agent' => $evaluation->agent
                ? ['id' => $evaluation->agent->id, 'name' => $evaluation->agent->name]
                : null,
            'evaluator' => $evaluation->evaluator
                ? ['id' => $evaluation->evaluator->id, 'name' => $evaluation->evaluator->name]
                : null,
            'scorecard' => $evaluation->scorecard
                ? ['id' => $evaluation->scorecard->id, 'name' => $evaluation->scorecard->name]
                : null,
            'updated_at' => $evaluation->updated_at?->toIso8601String(),
        ];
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
                $map[(string) $extension] = [
                    'id' => $user->id,
                    'name' => $user->name,
                ];
            }
        }

        return $map;
    }

    /**
     * @param  Collection<int, CallRecording>  $recordings
     * @param  array<string, array{id:int,name:string}>  $agentsByExtension
     * @return array<int, array{id:int,name:string}|null>
     */
    /**
     * @param  Collection<int, CallRecording>  $recordings
     * @return array<int, string|null> recording id => inbound|outbound|null
     */
    private function recordingDirections(Team $team, Collection $recordings): array
    {
        if ($recordings->isEmpty()) {
            return [];
        }

        $ids = $recordings
            ->pluck('uniqueid')
            ->merge($recordings->pluck('linkedid'))
            ->filter()
            ->unique()
            ->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $connection = config('asterisk.connection', 'asterisk');

        try {
            $rows = DB::connection($connection)
                ->table('cdr')
                ->where('accountcode', $team->asterisk_key)
                ->where(fn ($q) => $q->whereIn('uniqueid', $ids)->orWhereIn('linkedid', $ids))
                ->get(['uniqueid', 'linkedid', 'dcontext', 'dst', 'channel', 'dstchannel', 'lastapp']);
        } catch (\Throwable) {
            return [];
        }

        $outboundContexts = array_filter([
            (string) config('asterisk.outbound.context', 'cc-outbound'),
            (string) config('asterisk.campaigns.context', 'cc-campaign'),
        ]);

        $byId = [];
        foreach ($rows as $row) {
            foreach ([(string) $row->uniqueid, (string) $row->linkedid] as $id) {
                if ($id !== '') {
                    $byId[$id][] = $row;
                }
            }
        }

        $result = [];
        foreach ($recordings as $recording) {
            $candidates = array_merge($byId[(string) $recording->uniqueid] ?? [], $byId[(string) $recording->linkedid] ?? []);
            $direction = null;
            foreach ($candidates as $row) {
                $context = (string) ($row->dcontext ?? '');
                if (in_array($context, $outboundContexts, true)) {
                    $direction = 'outbound';
                    break;
                }
                if ($context !== '' && str_starts_with($context, (string) $team->asterisk_key)) {
                    $direction = 'inbound';
                }
            }
            $result[$recording->id] = $direction;
        }

        return $result;
    }

    private function recordingAgents(
        Team $team,
        Collection $recordings,
        array $agentsByExtension,
    ): array {
        if ($recordings->isEmpty() || $agentsByExtension === []) {
            return [];
        }

        $ids = $recordings
            ->pluck('uniqueid')
            ->merge($recordings->pluck('linkedid'))
            ->filter()
            ->unique()
            ->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $connection = config('asterisk.connection', 'asterisk');

        try {
            $rows = DB::connection($connection)
                ->table('cdr')
                ->where('accountcode', $team->asterisk_key)
                ->where(fn ($q) => $q->whereIn('uniqueid', $ids)->orWhereIn('linkedid', $ids))
                ->get(['uniqueid', 'linkedid', 'channel', 'dstchannel', 'dcontext', 'lastapp']);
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
}
