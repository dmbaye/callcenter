<?php

namespace App\Http\Controllers\Messaging;

use App\Enums\TeamPermission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Messaging\StoreMessagingChannelRequest;
use App\Models\Campaign;
use App\Models\MessagingChannel;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class MessagingChannelController extends Controller
{
    public function index(Team $currentTeam): Response
    {
        abort_unless(request()->user()?->hasTeamPermission($currentTeam, TeamPermission::ManageMessaging), 403);

        return Inertia::render('messaging/Channels', [
            'channels' => $currentTeam->messagingChannels()
                ->latest()
                ->get(['id', 'name', 'provider', 'type', 'external_id', 'status', 'last_synced_at', 'created_at']),
            'queues' => $currentTeam->callQueues()
                ->whereNotIn('id', $currentTeam->campaigns()->where('kind', Campaign::KIND_OUTBOUND)->whereNotNull('call_queue_id')->pluck('call_queue_id'))
                ->orderBy('name')
                ->get(['id', 'name']),
            'messagingSettings' => [
                'messaging_hours_queue_id' => $currentTeam->messaging_hours_queue_id,
                'messaging_auto_reply_enabled' => (bool) $currentTeam->messaging_auto_reply_enabled,
                'messaging_closed_message' => $currentTeam->messaging_closed_message,
                'messaging_holiday_message' => $currentTeam->messaging_holiday_message,
                'messaging_emergency_message' => $currentTeam->messaging_emergency_message,
                'messaging_auto_reply_cooldown_hours' => (int) ($currentTeam->messaging_auto_reply_cooldown_hours ?? 12),
            ],
        ]);
    }

    public function store(
        StoreMessagingChannelRequest $request,
        Team $currentTeam
    ): RedirectResponse {
        abort_unless(
            request()
                ->user()
                ?->hasTeamPermission($currentTeam, TeamPermission::ManageMessaging),
            403
        );

        $currentTeam
            ->messagingChannels()
            ->create($request->validated() + ['status' => 'active']);

        return back()->with('success', __('Messaging channel connected.'));
    }

    public function destroy(
        Team $currentTeam,
        MessagingChannel $channel
    ): RedirectResponse {
        abort_unless(request()->user()?->hasTeamPermission($currentTeam, TeamPermission::ManageMessaging), 403);
        abort_unless($channel->team_id === $currentTeam->id, 404);

        $channel->forceFill([
            'status' => 'inactive',
            'access_token' => null,
            'refresh_token' => null,
            'webhook_secret' => null,
        ])->save();

        return back()
            ->with('success', __('Messaging channel disconnected. Conversations were kept.'));
    }

    public function updateSettings(Team $currentTeam): RedirectResponse
    {
        abort_unless(request()->user()?->hasTeamPermission($currentTeam, TeamPermission::ManageMessaging), 403);

        $validated = request()->validate([
            'messaging_hours_queue_id' => ['nullable', 'integer', 'exists:call_queues,id'],
            'messaging_auto_reply_enabled' => ['nullable', 'boolean'],
            'messaging_closed_message' => ['nullable', 'string', 'max:2000'],
            'messaging_holiday_message' => ['nullable', 'string', 'max:2000'],
            'messaging_emergency_message' => ['nullable', 'string', 'max:2000'],
            'messaging_auto_reply_cooldown_hours' => ['nullable', 'integer', 'min:0', 'max:8760'],
        ]);

        $queueId = $validated['messaging_hours_queue_id'] ?? null;
        if ($queueId) {
            $ownsQueue = $currentTeam->callQueues()->whereKey($queueId)->exists();
            abort_unless($ownsQueue, 422);
        }

        $currentTeam->forceFill([
            'messaging_hours_queue_id' => $queueId,
            'messaging_auto_reply_enabled' => (bool) ($validated['messaging_auto_reply_enabled'] ?? false),
            'messaging_closed_message' => $this->emptyToNull($validated['messaging_closed_message'] ?? null),
            'messaging_holiday_message' => $this->emptyToNull($validated['messaging_holiday_message'] ?? null),
            'messaging_emergency_message' => $this->emptyToNull($validated['messaging_emergency_message'] ?? null),
            'messaging_auto_reply_cooldown_hours' => (int) ($validated['messaging_auto_reply_cooldown_hours'] ?? 12),
        ])->save();

        return back()->with('success', __('Messaging settings saved.'));
    }

    private function emptyToNull(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
