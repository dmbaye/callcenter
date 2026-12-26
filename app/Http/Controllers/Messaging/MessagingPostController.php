<?php

namespace App\Http\Controllers\Messaging;

use App\Enums\TeamPermission;
use App\Http\Controllers\Controller;
use App\Models\MessagingChannel;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;
use Inertia\Response;

class MessagingPostController extends Controller
{
    public function index(
        Request $request,
        Team $currentTeam,
    ): Response {
        abort_unless($request->user()?->hasTeamPermission($currentTeam, TeamPermission::ViewMessaging), 403);

        $channels = $currentTeam->messagingChannels()
            ->where('provider', 'meta')
            ->where('type', 'facebook_page')
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'provider', 'external_id', 'status']);

        $selectedChannel = null;
        $posts = [];
        $error = null;

        $channelId = $request->integer('channel');
        if ($channelId > 0) {
            $selectedChannel = $channels->firstWhere('id', $channelId);
        }
        if (! $selectedChannel) {
            $selectedChannel = $channels->first();
        }

        if ($selectedChannel) {
            $channel = MessagingChannel::query()
                ->where('team_id', $currentTeam->id)
                ->find($selectedChannel->id);

            if ($channel && $channel->access_token && $channel->external_id) {
                $version = config('services.meta.graph_version', 'v23.0');
                $response = Http::get("https://graph.facebook.com/{$version}/{$channel->external_id}/posts", [
                    'fields' => 'id,message,story,created_time,permalink_url,full_picture,shares,likes.summary(true).limit(0),comments.summary(true).limit(10){id,message,from{name,id},created_time,like_count,comment_count}',
                    'limit' => 20,
                    'access_token' => $channel->access_token,
                ]);

                if ($response->successful()) {
                    $posts = $response->json('data') ?? [];
                } else {
                    $error = $response->json('error.message') ?: 'Could not load posts from Meta.';
                }
            } else {
                $error = 'Selected channel is missing an access token or external ID.';
            }
        }

        return Inertia::render('messaging/Posts', [
            'channels' => $channels,
            'selectedChannelId' => $selectedChannel?->id,
            'posts' => $posts,
            'error' => $error,
        ]);
    }

    public function store(
        Request $request,
        Team $currentTeam,
    ): RedirectResponse {
        abort_unless($request->user()?->hasTeamPermission($currentTeam, TeamPermission::ManageMessaging), 403);

        $validated = $request->validate([
            'channel_id' => ['required', 'integer'],
            'message' => ['required', 'string', 'max:5000'],
        ]);

        $channel = MessagingChannel::query()
            ->where('team_id', $currentTeam->id)
            ->where('provider', 'meta')
            ->where('type', 'facebook_page')
            ->findOrFail((int) $validated['channel_id']);

        if (! $channel->access_token || ! $channel->external_id) {
            return back()->with('error', __('Channel is missing access token or page ID.'));
        }

        $version = config('services.meta.graph_version', 'v23.0');
        $response = Http::asForm()->post("https://graph.facebook.com/{$version}/{$channel->external_id}/feed", [
            'message' => $validated['message'],
            'access_token' => $channel->access_token,
        ]);

        if ($response->failed()) {
            return back()->with('error', $response->json('error.message') ?: __('Could not publish post.'));
        }

        return redirect()->route('messaging.posts.index', ['current_team' => $currentTeam->slug, 'channel' => $channel->id])
            ->with('success', __('Post published.'));
    }
}
