<?php

namespace App\Notifications;

use App\Models\QaEvaluation;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class QaEvaluationFailedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{label:string,audio_timestamp_start:?int}>  $failedCriteria
     * @param  list<string>  $failureReasons
     */
    public function __construct(
        public string $evaluationId,
        public int $teamId,
        public int $agentId,
        public ?int $callRecordingId,
        public string $scorecardName,
        public ?string $totalScore,
        public string $passThreshold,
        public bool $autoFailed,
        public array $failedCriteria,
        public string $evaluatorName,
        public string $coachingUrl,
        public array $failureReasons = [],
    ) {}

    public static function fromEvaluation(QaEvaluation $evaluation): self
    {
        $evaluation->loadMissing([
            'scorecard:id,name,pass_threshold',
            'evaluator:id,name',
            'callRecording:id',
            'items.criterion:id,label,max_points,is_auto_fail',
        ]);

        $failedCriteria = $evaluation->items
            ->filter(function ($item): bool {
                $criterion = $item->criterion;

                if ($criterion === null) {
                    return false;
                }

                $maxPoints = (float) $criterion->max_points;
                $scoreValue = (float) ($item->score_value ?? 0);

                return $scoreValue < $maxPoints;
            })
            ->sortByDesc(fn ($item) => $item->criterion?->is_auto_fail ? 1 : 0)
            ->map(fn ($item) => [
                'label' => (string) ($item->criterion?->label ?? __('Criterion')),
                'audio_timestamp_start' => $item->audio_timestamp_start !== null ? (int) $item->audio_timestamp_start : null,
            ])
            ->values()
            ->all();

        $failureReasons = [];
        if ($evaluation->auto_failed) {
            $failureReasons[] = 'auto_fail';
        }
        if ($evaluation->passed === false) {
            $failureReasons[] = 'below_threshold';
        }

        $teamSlug = $evaluation->relationLoaded('team') ? $evaluation->team?->slug : $evaluation->team()->value('slug');

        return new self(
            evaluationId: (string) $evaluation->id,
            teamId: (int) $evaluation->team_id,
            agentId: (int) $evaluation->agent_id,
            callRecordingId: $evaluation->call_recording_id ? (int) $evaluation->call_recording_id : null,
            scorecardName: (string) ($evaluation->scorecard?->name ?? __('Scorecard')),
            totalScore: $evaluation->total_score !== null ? (string) $evaluation->total_score : null,
            passThreshold: (string) ($evaluation->scorecard?->pass_threshold ?? '0.00'),
            autoFailed: (bool) $evaluation->auto_failed,
            failedCriteria: $failedCriteria,
            evaluatorName: (string) ($evaluation->evaluator?->name ?? __('QA')),
            coachingUrl: '/'.($teamSlug ?? '').'/qa/evaluations/'.$evaluation->id,
            failureReasons: $failureReasons,
        );
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database', 'broadcast'];

        $mailEnabled = (bool) data_get($notifiable, 'notification_preferences.qa_failure_mail', false);
        if ($mailEnabled && method_exists($notifiable, 'routeNotificationForMail') && $notifiable->routeNotificationForMail('mail')) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->payload();
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->payload());
    }

    public function toMail(object $notifiable): MailMessage
    {
        $status = $this->autoFailed ? __('Auto-fail') : __('Below threshold');

        $mail = (new MailMessage)
            ->subject(__('QA evaluation needs your attention'))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name ?? '']))
            ->line(__('A QA evaluation was submitted for one of your calls.'))
            ->line(__('Scorecard: :name', ['name' => $this->scorecardName]))
            ->line(__('Result: :status', ['status' => $status]))
            ->line(__('Score: :score / :threshold', [
                'score' => $this->totalScore ?? '—',
                'threshold' => $this->passThreshold,
            ]))
            ->action(__('Open coaching view'), url($this->coachingUrl));

        foreach (array_slice($this->failedCriteria, 0, 5) as $criterion) {
            $suffix = $criterion['audio_timestamp_start'] !== null
                ? ' ('.gmdate('i:s', (int) $criterion['audio_timestamp_start']).')'
                : '';
            $mail->line('- '.$criterion['label'].$suffix);
        }

        return $mail;
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('teams.'.$this->teamId.'.agents.'.$this->agentId.'.qa')];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return [
            'kind' => 'qa_evaluation_failed',
            'evaluation_id' => $this->evaluationId,
            'team_id' => $this->teamId,
            'agent_id' => $this->agentId,
            'call_recording_id' => $this->callRecordingId,
            'scorecard_name' => $this->scorecardName,
            'total_score' => $this->totalScore,
            'pass_threshold' => $this->passThreshold,
            'auto_failed' => $this->autoFailed,
            'failed_criteria' => $this->failedCriteria,
            'evaluator_name' => $this->evaluatorName,
            'coaching_url' => $this->coachingUrl,
            'failure_reasons' => $this->failureReasons,
            'title' => $this->autoFailed ? __('QA auto-fail') : __('QA evaluation below threshold'),
            'message' => $this->autoFailed
                ? __('An evaluation was auto-failed. Review the coaching feedback.')
                : __('An evaluation scored below the pass threshold. Review the coaching feedback.'),
        ];
    }
}
