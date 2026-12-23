<?php

namespace App\Http\Controllers\Messaging;

use App\Enums\TeamPermission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Messaging\StoreMessagingChannelRequest;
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
        ]);
    }

    public function store(StoreMessagingChannelRequest $request, Team $currentTeam): RedirectResponse
    {
        abort_unless(request()->user()?->hasTeamPermission($currentTeam, TeamPermission::ManageMessaging), 403);

        $currentTeam->messagingChannels()->create($request->validated() + ['status' => 'active']);

        return back()->with('success', __('Messaging channel connected.'));
    }

    public function destroy(Team $currentTeam, MessagingChannel $channel): RedirectResponse
    {
        abort_unless(request()->user()?->hasTeamPermission($currentTeam, TeamPermission::ManageMessaging), 403);
        abort_unless($channel->team_id === $currentTeam->id, 404);

        $channel->delete();

        return back()->with('success', __('Messaging channel removed.'));
    }
}
