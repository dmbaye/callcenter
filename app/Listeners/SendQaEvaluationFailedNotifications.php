<?php

namespace App\Listeners;

use App\Events\EvaluationFailed;
use App\Models\QaEvaluation;
use App\Models\User;
use App\Notifications\QaAutoFailEscalatedNotification;
use App\Notifications\QaEvaluationFailedNotification;
use Illuminate\Support\Facades\Notification;

class SendQaEvaluationFailedNotifications
{
    public function handle(EvaluationFailed $event): void
    {
        $evaluation = QaEvaluation::query()
            ->with(['team:id,slug', 'scorecard:id,name,pass_threshold,notify_supervisor_on_autofail', 'agent:id,name', 'evaluator:id,name', 'items.criterion:id,label,max_points,is_auto_fail'])
            ->find($event->evaluation->id);

        if ($evaluation === null || ! $evaluation->isFailedNotation()) {
            return;
        }

        // Idempotency: only send once per failed submission.
        $claimed = QaEvaluation::query()
            ->whereKey($evaluation->id)
            ->whereNull('failed_notified_at')
            ->update(['failed_notified_at' => now()]);

        if ($claimed === 0) {
            return;
        }

        $evaluation->refresh()->loadMissing(['team:id,slug', 'scorecard:id,name,pass_threshold,notify_supervisor_on_autofail', 'agent:id,name', 'evaluator:id,name', 'items.criterion:id,label,max_points,is_auto_fail']);

        $agent = $evaluation->agent;
        if ($agent !== null) {
            $agent->notify(QaEvaluationFailedNotification::fromEvaluation($evaluation));
        }

        if ($evaluation->auto_failed && $evaluation->scorecard?->notify_supervisor_on_autofail) {
            $supervisors = User::query()
                ->whereHas('teams', function ($query) use ($evaluation): void {
                    $query->where('teams.id', $evaluation->team_id)
                        ->whereIn('team_user.role', ['owner', 'admin', 'supervisor']);
                })
                ->whereKeyNot($evaluation->agent_id)
                ->get();

            if ($supervisors->isNotEmpty()) {
                Notification::send($supervisors, QaAutoFailEscalatedNotification::fromEvaluation($evaluation));
            }
        }
    }
}
