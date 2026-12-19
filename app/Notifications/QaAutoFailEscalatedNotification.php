<?php

namespace App\Notifications;

use App\Models\QaEvaluation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class QaAutoFailEscalatedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{label:string,audio_timestamp_start:?int}>  $failedCriteria
     */
    public function __construct(
        public string $evaluationId,
        public int $teamId,
        public int $agentId,
        public string $agentName,
        public string $scorecardName,
        public string $coachingUrl,
        public array $failedCriteria = [],
    ) {}

    public static function fromEvaluation(QaEvaluation $evaluation): self
    {
        $evaluation->loadMissing(['agent:id,name', 'scorecard:id,name', 'team:id,slug', 'items.criterion:id,label,max_points,is_auto_fail']);

        $failedCriteria = $evaluation->items
            ->filter(fn ($item) => (bool) $item->criterion?->is_auto_fail && (float) ($item->score_value ?? 0) < (float) ($item->criterion?->max_points ?? 0))
            ->map(fn ($item) => [
                'label' => (string) ($item->criterion?->label ?? __('Criterion')),
                'audio_timestamp_start' => $item->audio_timestamp_start !== null ? (int) $item->audio_timestamp_start : null,
            ])
            ->values()
            ->all();

        $teamSlug = $evaluation->relationLoaded('team') ? $evaluation->team?->slug : $evaluation->team()->value('slug');

        return new self(
            evaluationId: (string) $evaluation->id,
            teamId: (int) $evaluation->team_id,
            agentId: (int) $evaluation->agent_id,
            agentName: (string) ($evaluation->agent?->name ?? __('Agent')),
            scorecardName: (string) ($evaluation->scorecard?->name ?? __('Scorecard')),
            coachingUrl: '/'.($teamSlug ?? '').'/qa/evaluations/'.$evaluation->id,
            failedCriteria: $failedCriteria,
        );
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->payload();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return [
            'kind' => 'qa_auto_fail_escalated',
            'evaluation_id' => $this->evaluationId,
            'team_id' => $this->teamId,
            'agent_id' => $this->agentId,
            'agent_name' => $this->agentName,
            'scorecard_name' => $this->scorecardName,
            'coaching_url' => $this->coachingUrl,
            'failed_criteria' => $this->failedCriteria,
            'title' => __('QA auto-fail escalation'),
            'message' => __(':agent received an auto-fail QA evaluation.', ['agent' => $this->agentName]),
        ];
    }
}
