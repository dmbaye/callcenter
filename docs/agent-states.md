# Agent states (Ready / Not ready / Wrap-up / DND / Logged out)

This document summarizes how agent presence/status works across the UI, Laravel backend, and Asterisk queue membership.

## 1) Canonical states

`App\Enums\AgentState` (`app/Enums/AgentState.php`) defines the menu states:

- `ready` — takes queue calls.
- `not_ready` — paused (optionally with a reason).
- `wrap_up` — paused to finish post-call work.
- `dnd` — paused; direct calls are declined too.
- `logged_out` — removed from queues even if the softphone stays registered.

Important enum methods:

- `pausesQueues()` — `not_ready`, `wrap_up`, `dnd` pause queue delivery.
- `asteriskReason(?string $reason)` — reason written to Asterisk queue members (`reason_paused`).
- `label()` / `labelWith()` — display labels.

## 2) Backend orchestrator

`App\Services\AgentStates` (`app/Services/AgentStates.php`) is the central state machine:

- `set(User, Team, AgentState, ?PauseReason, ?string $label)`
  - Normalizes reason (only for `not_ready`).
  - Closes previous `AgentStateLog` row and creates a new one.
  - Persists current `AgentStatus` (`state`, `pause_reason_id`, `reason`, `changed_at`).
  - Applies the state to Asterisk queues and notifies monitoring.
- `apply()` pushes state to queues when the agent is online (or leaves queues for `logged_out`).
- `heartbeat()` is used by softphone presence pings: keeps/join queues in the chosen state, or leaves queues when logged out.
- `enterMeeting()` converts `ready`/`wrap_up` to `not_ready` with reason `"Réunion vidéo"`; it does **not** override an explicit pause/DND/logged-out choice.
- `isInMeetingPause()` detects only that special meeting pause.
- `payload()` returns the UI payload (`status`, `state`, `stateLabel`, `reason`, `reasonId`, `since`).

Persistence:

- `App\Models\AgentStatus` — current state per team/user.
- `App\Models\AgentStateLog` — state history (start/end, reason).
- `App\Models\PauseReason` / `Team::pauseReasons()` — selectable NotReady reasons.

## 3) Asterisk queue membership bridge

`App\Services\AsteriskQueueMembers` (`app/Services/AsteriskQueueMembers.php`) maps agent state/presence to realtime `queue_members`:

- `join($user, $team, ?['paused'=>bool,'reason'=>string])`
  - Adds/updates the agent in team queues (`PJSIP/{extension}` interface).
  - If an explicit pause payload is provided, writes `paused` / `reason_paused`.
  - If no payload is provided (re-join/heartbeat/new assignment), preserves existing pause.
  - Removes rows for queues the agent is no longer assigned to.
- `leave()` / `leaveInterface()` remove queue membership.
- `setPaused()` updates paused/reason for assigned queue rows.
- `status()/statusesFor()` compute `offline|available|paused`.
- `touch()/lastSeen()` track softphone heartbeat presence.

`AgentStates::pauseFor()` is the bridge:

```php
[
  'paused' => $status->state->pausesQueues(),
  'reason' => $status->state->asteriskReason($status->reason),
]
```

Listeners related to team/queue lifecycle:

- `App\Listeners\LeavePreviousTeamQueues`
- `App\Listeners\RemoveAgentFromAsteriskQueues`

## 4) HTTP/control surfaces

- `App\Http\Controllers\PauseController` (`status/update/store/destroy/join/leave`) — status menu / pause reason actions.
- `App\Http\Controllers\SupervisorMonitoringController` — supervisor monitoring/status snapshots/actions.
- `App\Http\Controllers\AgentLogsController` — agent state logs.
- `App\Http\Controllers\MeetingsController::pauseForMeeting()/clearMeetingPause()`
  - On meeting join flow, attempts to pause the agent via `AgentStates::enterMeeting()`.
  - Internal-only teams skip queue pause; stale meeting pause can be cleared back to Ready.
  - Asterisk/DB failures are reported but do not block joining.
- `App\Http\Controllers\LiveKitWebhookController::participantJoined()`
  - Backstop for `participant_joined` webhook: re-applies `enterMeeting()` for `u{id}` participant identities.

## 5) Frontend

Main pieces:

- `resources/js/composables/useAgentQueue.ts`
  - Loads current state (`/presence/status` route helper), sets state (`agent-state` route), joins/leaves queues on softphone register/unregister, keeps heartbeat.
  - Serializes state requests to avoid out-of-order transitions.
  - `finishWrapUp()` returns to `ready` only when the current state is still `wrap_up`.
- `resources/js/components/AgentStatusMenu.vue`
  - Status menu UI + shortcuts (`Ctrl+Alt+R/N/Z`).
- `resources/js/components/GlobalIncomingCall.vue`
  - In-call UI and post-call wrapup handling; can finish wrapup after outcome save/skip.
- `resources/js/pages/settings/PauseReasons.vue`
  - Pause reason management UI.
- Monitoring/log views:
  - `resources/js/pages/monitoring/Index.vue` (+ `useLiveMonitoring`)
  - `resources/js/pages/agent-logs/Index.vue`
  - `resources/js/components/AgentPerformanceTable.vue`

## 6) Campaign wrap-up (related but different)

Campaign dialing also uses “wrapup”, but it is not the same as `AgentState::WrapUp`:

- Agent state wrap-up: `AgentState::WrapUp` (agent availability/pause state).
- Contact/campaign wrap-up: `App\Enums\ContactStatus::Wrapup` (contact disposition lifecycle).
- `App\Services\CampaignDialer::agentsInWrapup()` treats agents with connected, not-yet-dispositioned campaign attempts as temporarily unavailable for new campaign dials.
- Campaign workspace UI (`resources/js/pages/campaigns/Workspace.vue`) manages campaign contact wrap-up/qualification flow.

## 7) Practical end-to-end flow

1. Agent selects a state in the UI (`useAgentQueue` / `AgentStatusMenu`).
2. `PauseController`/agent-state endpoint calls `AgentStates::set()`.
3. `AgentStates` persists `AgentStatus` + `AgentStateLog`.
4. `AgentStates::apply()/pauseFor()` maps state to queue pause payload.
5. `AsteriskQueueMembers` updates realtime `queue_members` (`paused`, `reason_paused`, join/leave).
6. Supervisor/agent-log screens read the resulting state/history.
7. Meeting join/webhook may temporarily force Ready/WrapUp into the meeting NotReady pause; only that meeting pause is auto-cleared.
