---
type: "query"
date: "2026-12-08T20:14:21.971903+00:00"
question: "What connects Ready, NotReady, WrapUp to the rest of the system?"
contributor: "graphify"
source_nodes: ["Ready", "NotReady", "WrapUp", "AgentState", "AgentStates", "AsteriskQueueMembers", "PauseController", "useAgentQueue.ts"]
---

# Q: What connects Ready, NotReady, WrapUp to the rest of the system?

## Answer

Expanded from original query via vocab: [ready, not, wrapup, wrap, agent, status, presence, state, pause, queue]. Core: AgentState enum (app/Enums/AgentState.php:9) defines Ready/NotReady/WrapUp/DoNotDisturb/LoggedOut with pausesQueues/asteriskReason/label/labelWith. Central orchestrator: AgentStates service (app/Services/AgentStates.php:24) set/apply/current/heartbeat/enterMeeting/isInMeetingPause/closeLog/pauseFor/reasons/forUsers; persists via AgentStateLog (app/Models/AgentStateLog.php:9) and AgentStatus (app/Models/AgentStatus.php:13), uses PauseReason/Team.pauseReasons. Queue bridge: AsteriskQueueMembers join/leave/status/touch/lastSeen (app/Services/AsteriskQueueMembers.php:19) + listeners LeavePreviousTeamQueues/RemoveAgentFromAsteriskQueues. Controllers: PauseController status/update/store/destroy/join/leave (app/Http/Controllers/PauseController.php:20), SupervisorMonitoringController.status, AgentLogsController.index, MeetingsController.pauseForMeeting/clearMeetingPause (app/Http/Controllers/MeetingsController.php:725/744), LiveKitWebhookController participant flow. Frontend: useAgentQueue.ts + callcenter types (AgentStateValue/PauseReason/QueueStatus), GlobalIncomingCall.vue wrapup UI (endWrapUp/saveWrapUp/pendingWrapUps), AgentPerformanceTable presenceLabel/variant, settings/PauseReasons.vue + pause reason routes. Campaign links: CampaignDialer.agentsInWrapup() and campaigns/Workspace.vue finishWrapUp; ContactStatus.Wrapup is separate contact-side wrapup. Tests: AgentStateTest.php, MeetingAgentStateTest.php, AgentLogsTest.php.

## Source Nodes

- Ready
- NotReady
- WrapUp
- AgentState
- AgentStates
- AsteriskQueueMembers
- PauseController
- useAgentQueue.ts