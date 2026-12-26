<?php

namespace App\Services\Messaging;

use App\Enums\MessagingConversationStatus;
use App\Enums\MessagingDirection;
use App\Enums\MessagingMessageStatus;
use App\Enums\TeamPermission;
use App\Events\Messaging\MessagingMessageReceived;
use App\Models\CrmRecordValue;
use App\Models\MessagingChannel;
use App\Models\MessagingConversation;
use App\Models\MessagingMessage;
use App\Notifications\NewMessagingMessageNotification;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MetaMessagingService
{
    public function verifyToken(): ?string
    {
        $token = config('services.meta.webhook_verify_token');

        return is_string($token) && $token !== '' ? $token : null;
    }

    public function isValidSignature(
        string $payload,
        ?string $signatureHeader,
    ): bool {
        $secret = config('services.meta.app_secret');

        if (! is_string($secret) || $secret === '' || ! is_string($signatureHeader) || ! str_starts_with($signatureHeader, 'sha256=')) {
            return false;
        }

        $expected = hash_hmac('sha256', $payload, $secret);

        return hash_equals($expected, substr($signatureHeader, 7));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handleWebhook(array $payload): void
    {
        if (($payload['object'] ?? null) !== 'page' && ($payload['object'] ?? null) !== 'instagram') {
            return;
        }

        foreach (($payload['entry'] ?? []) as $entry) {
            $pageId = (string) ($entry['id'] ?? '');

            foreach (($entry['messaging'] ?? []) as $event) {
                $this->handleMessagingEvent((string) ($payload['object'] ?? ''), $pageId, $event);
                $this->handleStatusEvent($pageId, $event);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function handleMessagingEvent(
        string $object,
        string $pageId,
        array $event,
    ): void {
        $senderId = (string) Arr::get($event, 'sender.id', '');
        $recipientId = (string) Arr::get($event, 'recipient.id', '');
        $message = $event['message'] ?? null;

        if ($senderId === '' || $recipientId === '' || ! is_array($message)) {
            return;
        }

        if (isset($message['is_echo'])) {
            $this->handleEcho($pageId, $event, $message);

            return;
        }

        $channel = MessagingChannel::query()
            ->where('provider', 'meta')
            ->where('external_id', $pageId !== '' ? $pageId : $recipientId)
            ->where('status', 'active')
            ->first();

        if (! $channel) {
            return;
        }

        $externalMessageId = isset($message['mid']) ? (string) $message['mid'] : null;
        $text = isset($message['text']) ? (string) $message['text'] : null;
        $attachments = is_array($message['attachments'] ?? null) ? $message['attachments'] : [];
        $sentAt = isset($event['timestamp']) ? Carbon::createFromTimestampMs((int) $event['timestamp']) : now();

        DB::transaction(function () use ($channel, $senderId, $externalMessageId, $text, $attachments, $sentAt, $event, $object): void {
            $conversation = MessagingConversation::query()->firstOrCreate(
                [
                    'messaging_channel_id' => $channel->id,
                    'external_conversation_id' => $senderId,
                ],
                [
                    'team_id' => $channel->team_id,
                    'contact_external_id' => $senderId,
                    'contact_name' => null,
                    'contact_handle' => $senderId,
                    'status' => MessagingConversationStatus::Open,
                    'crm_record_id' => $this->matchCrmRecordId($channel->team_id, $senderId),
                ]
            );

            $messageModel = MessagingMessage::query()->firstOrCreate(
                [
                    'messaging_channel_id' => $channel->id,
                    'external_message_id' => $externalMessageId,
                ],
                [
                    'team_id' => $channel->team_id,
                    'messaging_conversation_id' => $conversation->id,
                    'direction' => MessagingDirection::Inbound,
                    'sender_type' => 'contact',
                    'body' => $text,
                    'payload' => $event,
                    'status' => MessagingMessageStatus::Received,
                    'sent_at' => $sentAt,
                ]
            );

            if ($messageModel->wasRecentlyCreated) {
                foreach ($attachments as $attachment) {
                    if (! is_array($attachment)) {
                        continue;
                    }

                    $url = Arr::get($attachment, 'payload.url');
                    $storagePath = null;
                    $mime = null;

                    if (is_string($url) && $url !== '') {
                        try {
                            $response = Http::timeout(10)->get($url);
                            if ($response->successful()) {
                                $mime = $response->header('Content-Type');
                                $ext = match (true) {
                                    is_string($mime) && str_contains($mime, 'jpeg') => 'jpg',
                                    is_string($mime) && str_contains($mime, 'png') => 'png',
                                    is_string($mime) && str_contains($mime, 'gif') => 'gif',
                                    is_string($mime) && str_contains($mime, 'webp') => 'webp',
                                    is_string($mime) && str_contains($mime, 'mp4') => 'mp4',
                                    is_string($mime) && str_contains($mime, 'webm') => 'webm',
                                    is_string($mime) && str_contains($mime, 'quicktime') => 'mov',
                                    is_string($mime) && str_contains($mime, 'mpeg') => 'mp3',
                                    is_string($mime) && str_contains($mime, 'ogg') => 'ogg',
                                    is_string($mime) && str_contains($mime, 'wav') => 'wav',
                                    is_string($mime) && str_contains($mime, 'pdf') => 'pdf',
                                    default => 'bin',
                                };
                                $storagePath = 'messaging/'.$channel->team_id.'/'.Str::uuid().'.'.$ext;
                                Storage::disk('public')->put($storagePath, $response->body());
                            }
                        } catch (\Throwable) {
                            // Best effort; keep original URL.
                        }
                    }

                    $messageModel->attachments()->create([
                        'type' => isset($attachment['type']) ? (string) $attachment['type'] : null,
                        'url' => is_string($url) ? $url : null,
                        'storage_path' => $storagePath,
                        'mime_type' => is_string($mime) ? $mime : null,
                        'payload' => $attachment,
                    ]);
                }
            }

            if (! $messageModel->wasRecentlyCreated) {
                return;
            }

            $preview = $text;
            if (($preview === null || $preview === '') && $attachments !== []) {
                $first = is_array($attachments[0] ?? null) ? $attachments[0] : [];
                $type = strtolower((string) ($first['type'] ?? 'file'));
                $preview = match ($type) {
                    'image', 'photo' => '[Photo]',
                    'video' => '[Video]',
                    'audio' => '[Audio]',
                    'file' => '[File]',
                    default => '['.ucfirst($type).']',
                };
            }

            $name = $conversation->contact_name ?: $this->lookupContactName($channel, $senderId);

            $conversation->forceFill([
                'contact_name' => $name ?: $conversation->contact_name,
                'last_message_at' => $sentAt,
                'last_message_preview' => mb_strimwidth((string) ($preview ?? ''), 0, 160, '…'),
                'unread_count' => $conversation->unread_count + 1,
                'status' => $conversation->status === MessagingConversationStatus::Closed ? MessagingConversationStatus::Open : $conversation->status,
                'metadata' => array_merge((array) $conversation->metadata, ['platform' => $object]),
            ])->save();

            broadcast(new MessagingMessageReceived($messageModel));

            if ($messageModel->wasRecentlyCreated) {
                $this->notifyTeam($channel, $messageModel);
                DB::afterCommit(fn () => app(MessagingAutoReplyService::class)->maybeReply($messageModel));
            }
        });
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array<string, mixed>  $message
     */
    private function handleEcho(
        string $pageId,
        array $event,
        array $message,
    ): void {
        $channel = MessagingChannel::query()
            ->where('provider', 'meta')
            ->where('external_id', $pageId)
            ->where('status', 'active')
            ->first();

        if (! $channel) {
            return;
        }

        $externalMessageId = isset($message['mid']) ? (string) $message['mid'] : null;
        if (! $externalMessageId) {
            return;
        }

        $existing = MessagingMessage::query()
            ->where('messaging_channel_id', $channel->id)
            ->where('external_message_id', $externalMessageId)
            ->first();

        if ($existing) {
            $existing->forceFill(['status' => MessagingMessageStatus::Sent])->save();
        }
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function handleStatusEvent(
        string $pageId,
        array $event,
    ): void {
        $channel = MessagingChannel::query()
            ->where('provider', 'meta')
            ->where('external_id', $pageId)
            ->where('status', 'active')
            ->first();

        if (! $channel) {
            return;
        }

        if (is_array($event['delivery'] ?? null)) {
            $mids = (array) ($event['delivery']['mids'] ?? []);
            if ($mids !== []) {
                MessagingMessage::query()
                    ->where('messaging_channel_id', $channel->id)
                    ->whereIn('external_message_id', array_map(strval(...), $mids))
                    ->update(['status' => MessagingMessageStatus::Delivered->value]);
            }
        }

        if (is_array($event['read'] ?? null)) {
            $watermark = (int) ($event['read']['watermark'] ?? 0);
            if ($watermark > 0) {
                $readAt = Carbon::createFromTimestampMs($watermark);
                MessagingMessage::query()
                    ->where('messaging_channel_id', $channel->id)
                    ->where('direction', MessagingDirection::Outbound)
                    ->whereNull('read_at')
                    ->where('sent_at', '<=', $readAt)
                    ->update(['status' => MessagingMessageStatus::Read->value, 'read_at' => $readAt]);
            }
        }
    }

    public function refreshChannelToken(MessagingChannel $channel): void
    {
        $token = $channel->access_token;
        $appSecret = config('services.meta.app_secret');
        $appId = config('services.meta.app_id');

        if (! is_string($token) || $token === '' || ! is_string($appSecret) || $appSecret === '' || ! is_string($appId) || $appId === '') {
            return;
        }

        $version = config('services.meta.graph_version', 'v27.0');
        $response = Http::get("https://graph.facebook.com/{$version}/oauth/access_token", [
            'grant_type' => 'fb_exchange_token',
            'client_id' => $appId,
            'client_secret' => $appSecret,
            'fb_exchange_token' => $token,
        ]);

        if (! $response->successful()) {
            return;
        }

        $newToken = $response->json('access_token');
        if (! is_string($newToken) || $newToken === '') {
            return;
        }

        $expiresIn = $response->json('expires_in');
        $channel->forceFill([
            'access_token' => $newToken,
            'token_expires_at' => is_numeric($expiresIn) ? now()->addSeconds((int) $expiresIn) : $channel->token_expires_at,
            'last_synced_at' => now(),
        ])->save();
    }

    private function notifyTeam(
        MessagingChannel $channel,
        MessagingMessage $message,
    ): void {
        $channel->loadMissing('team.members');
        $team = $channel->team;
        if (! $team) {
            return;
        }

        $message->loadMissing('conversation');
        $conversation = $message->conversation;
        $recipients = $team->members->filter(function ($user) use ($team, $conversation) {
            if ($conversation && $conversation->assigned_to_user_id) {
                return (int) $user->id === (int) $conversation->assigned_to_user_id
                    && $user->hasTeamPermission($team, TeamPermission::ViewMessaging);
            }

            return $user->hasTeamPermission($team, TeamPermission::ManageMessaging);
        });

        if ($recipients->isEmpty()) {
            return;
        }

        Notification::send($recipients, new NewMessagingMessageNotification(
            messageId: $message->id,
            teamId: (int) $message->team_id,
            conversationId: (int) $message->messaging_conversation_id,
            conversationUrl: '/'.$team->slug.'/messaging/inbox?conversation='.$message->messaging_conversation_id,
            senderName: $conversation?->contact_name ?: $conversation?->contact_handle ?: __('Contact'),
            channelName: $channel->type?->label() ?? $channel->name,
            preview: mb_strimwidth((string) ($message->body ?? '[attachment]'), 0, 120, '…'),
        ));
    }

    private function matchCrmRecordId(
        int $teamId,
        string $identifier,
    ): ?int {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $identifier) ?: '';
        $phoneMatch = strlen($digits) >= 6 ? substr($digits, -8) : '';
        $email = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? strtolower($identifier) : null;

        $match = CrmRecordValue::query()
            ->where('team_id', $teamId)
            ->where(function ($query) use ($identifier, $phoneMatch, $email): void {
                $query->where('value_string', $identifier)
                    ->orWhere('value_text', $identifier);

                if ($phoneMatch !== '') {
                    $query->orWhere('value_string', 'like', '%'.$phoneMatch.'%')
                        ->orWhere('value_text', 'like', '%'.$phoneMatch.'%');
                }

                if ($email) {
                    $query->orWhere('value_string', $email)
                        ->orWhere('value_text', $email);
                }
            })
            ->value('crm_record_id');

        return is_numeric($match) ? (int) $match : null;
    }

    private function lookupContactName(
        MessagingChannel $channel,
        string $senderId,
    ): ?string {
        if (! $channel->access_token || $senderId === '') {
            return null;
        }

        $version = config('services.meta.graph_version', 'v27.0');
        $fields = $channel->type?->value === 'instagram'
            ? 'name,username,profile_pic'
            : 'name,first_name,last_name';

        $response = Http::get("https://graph.facebook.com/{$version}/{$senderId}", [
            'fields' => $fields,
            'access_token' => $channel->access_token,
        ]);

        if (! $response->successful()) {
            return null;
        }

        $name = $response->json('name');
        if (is_string($name) && trim($name) !== '') {
            return trim($name);
        }

        $username = $response->json('username');
        if (is_string($username) && trim($username) !== '') {
            return '@'.ltrim(trim($username), '@');
        }

        $parts = array_filter([
            is_string($response->json('first_name')) ? trim((string) $response->json('first_name')) : null,
            is_string($response->json('last_name')) ? trim((string) $response->json('last_name')) : null,
        ]);

        return $parts !== [] ? implode(' ', $parts) : null;
    }
}
