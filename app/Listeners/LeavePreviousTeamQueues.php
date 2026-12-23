<?php

namespace App\Listeners;

use App\Events\CurrentTeamSwitched;
use App\Services\Asterisk\AsteriskQueueMembers;
use App\Services\MonitoringNotifier;
use App\Services\Telephony\AgentStates;

/**
 * An agent works in one team at a time: switching teams takes them out of
 * the previous team's queues. The softphone re-registers with the new
 * team's extension and joins its queues.
 */
class LeavePreviousTeamQueues
{
    public function __construct(
        private AsteriskQueueMembers $members,
        private MonitoringNotifier $notifier,
        private AgentStates $states,
    ) {}

    public function handle(CurrentTeamSwitched $event): void
    {
        if ($event->previous === null || $event->previous->is($event->current)) {
            return;
        }

        $this->members->leave($event->user, $event->previous);
        $this->states->stopTracking($event->user, $event->previous);
        $this->notifier->notifyTeam($event->previous);
    }
}
