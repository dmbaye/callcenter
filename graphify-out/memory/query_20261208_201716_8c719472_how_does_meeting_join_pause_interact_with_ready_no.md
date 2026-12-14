---
type: "query"
date: "2026-12-08T20:17:16.892028+00:00"
question: "How does meeting join/pause interact with Ready NotReady WrapUp agent states?"
contributor: "graphify"
source_nodes: ["MeetingsController", "LiveKitWebhookController", "AgentStates", "AgentState", "MeetingAgentStateTest.php"]
---

# Q: How does meeting join/pause interact with Ready NotReady WrapUp agent states?

## Answer

Expanded vocab: [enterMeeting, isInMeetingPause, pauseForMeeting, clearMeetingPause, LiveKitWebhookController, participantJoined, meeting, pause]. MeetingsController.joined() calls pauseForMeeting() (app/Http/Controllers/MeetingsController.php:~375/725): if team is internal-only clears meeting pause; else AgentStates.enterMeeting() (app/Services/AgentStates.php:122) forces Ready/WrapUp -> NotReady with reason 'Réunion vidéo', but preserves existing NotReady(reason)/DND/LoggedOut; failures reported but do not block meeting. clearMeetingPause() (L744) resets to Ready only if current state is the meeting pause (isInMeetingPause L138). LiveKitWebhookController.participantJoined() (app/Http/Controllers/LiveKitWebhookController.php:66) backstops by calling states.enterMeeting() on participant_joined webhook (identity u{id}). AgentStates.set() persists AgentStateLog/AgentStatus and applies to Asterisk queues via pauseFor()/AsteriskQueueMembers.

## Source Nodes

- MeetingsController
- LiveKitWebhookController
- AgentStates
- AgentState
- MeetingAgentStateTest.php