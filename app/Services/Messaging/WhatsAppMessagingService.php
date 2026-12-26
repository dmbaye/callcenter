<?php

namespace App\Services\Messaging;

use App\Enums\MessagingConversationStatus;
use App\Enums\MessagingDirection;
use App\Enums\MessagingMessageStatus;
use App\Enums\MessagingProvider;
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

class WhatsAppMessagingService
{
    public function verifyToken(): ?string
    {
        $token = config('services.whatsapp.webhook_verify_token') ?: config('services.meta.webhook_verify_token');

        return is_string($token) && $token !== '' ? $token : null;
    }

    public function isValidSignature(
        string $payload,
        ?string $signatureHeader,
    ): bool {
        $secret = config('services.whatsapp.app_secret')
            ?: config('services.meta.app_secret');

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
        if (($payload['object'] ?? null) !== 'whatsapp_business_account') {
            return;
        }

        foreach (($payload['entry'] ?? []) as $entry) {
            foreach (($entry['changes'] ?? []) as $change) {
                $value = $change['value'] ?? null;
                if (! is_array($value)) {
                    continue;
                }

                $phoneNumberId = (string) Arr::get($value, 'metadata.phone_number_id', '');
                if ($phoneNumberId === '') {
                    continue;
                }

                $channel = MessagingChannel::query()
                    ->where('provider', MessagingProvider::Meta)
                    ->where('type', 'whatsapp')
                    ->where('external_id', $phoneNumberId)
                    ->where('status', 'active')
                    ->first();

                if (! $channel) {
                    continue;
                }

                foreach (($value['messages'] ?? []) as $message) {
                    if (is_array($message)) {
                        $this->handleInboundMessage($channel, $value, $message);
                    }
                }

                foreach (($value['statuses'] ?? []) as $status) {
                    if (is_array($status)) {
                        $this->handleStatus($channel, $status);
                    }
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $value
     * @param  array<string, mixed>  $message
     */
    private function handleInboundMessage(
        MessagingChannel $channel,
        array $value,
        array $message,
    ): void {
        $from = (string) ($message['from'] ?? '');
        $externalMessageId = (string) ($message['id'] ?? '');
        if ($from === '' || $externalMessageId === '') {
            return;
        }

        $type = (string) ($message['type'] ?? 'text');
        $body = $this->extractBody($message, $type);
        $sentAt = isset($message['timestamp']) ? Carbon::createFromTimestamp((int) $message['timestamp']) : now();
        $contactName = (string) Arr::get($value, 'contacts.0.profile.name', '');

        DB::transaction(function () use ($channel, $from, $externalMessageId, $body, $sentAt, $contactName, $message, $type): void {
            $conversation = MessagingConversation::query()->firstOrCreate(
                [
                    'messaging_channel_id' => $channel->id,
                    'external_conversation_id' => $from,
                ],
                [
                    'team_id' => $channel->team_id,
                    'contact_external_id' => $from,
                    'contact_name' => $contactName !== '' ? $contactName : null,
                    'contact_handle' => $from,
                    'status' => MessagingConversationStatus::Open,
                    'crm_record_id' => $this->matchCrmRecordId($channel->team_id, $from),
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
                    'body' => $body,
                    'payload' => $message,
                    'status' => MessagingMessageStatus::Received,
                    'sent_at' => $sentAt,
                ]
            );

            if ($messageModel->wasRecentlyCreated) {
                $this->storeMediaAttachment($channel, $messageModel, $message, $type);
            }

            $preview = $body;
            if (($preview === null || $preview === '')) {
                $preview = match ($type) {
                    'image' => '[Photo]',
                    'video' => '[Video]',
                    'audio' => '[Audio]',
                    'document' => '[File]',
                    default => '[Message]',
                };
            }

            $conversation->forceFill([
                'contact_name' => $contactName !== '' ? $contactName : $conversation->contact_name,
                'last_message_at' => $sentAt,
                'last_message_preview' => mb_strimwidth((string) $preview, 0, 160, '…'),
                'unread_count' => $conversation->unread_count + 1,
                'status' => $conversation->status === MessagingConversationStatus::Closed ? MessagingConversationStatus::Open : $conversation->status,
            ])->save();

            broadcast(new MessagingMessageReceived($messageModel));

            if ($messageModel->wasRecentlyCreated) {
                $this->notifyTeam($channel, $messageModel);
                DB::afterCommit(fn () => app(MessagingAutoReplyService::class)->maybeReply($messageModel));
            }
        });
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function extractBody(
        array $message,
        string $type,
    ): ?string {
        return match ($type) {
            'text' => isset($message['text']['body'])
                ? (string) $message['text']['body']
                : null,
            'image', 'video', 'audio', 'document' => isset($message[$type]['caption'])
                ? (string) $message[$type]['caption']
                : null,
            'button' => isset($message['button']['text'])
                ? (string) $message['button']['text']
                : null,
            'interactive' => Arr::get($message, 'interactive.button_reply.title')
                ?? Arr::get($message, 'interactive.list_reply.title'),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function storeMediaAttachment(
        MessagingChannel $channel,
        MessagingMessage $messageModel,
        array $message,
        string $type,
    ): void {
        if (! in_array($type, ['image', 'video', 'audio', 'document'], true)) {
            return;
        }

        $mediaId = Arr::get($message, $type.'.id');
        if (! is_string($mediaId) || $mediaId === '' || ! $channel->access_token) {
            return;
        }

        $version = config('services.whatsapp.graph_version', config('services.meta.graph_version', 'v27.0'));
        $media = Http::withToken($channel->access_token)
            ->get("https://graph.facebook.com/{$version}/{$mediaId}");
        if (! $media->successful()) {
            return;
        }

        $url = $media->json('url');
        $mime = $media->json('mime_type');
        if (! is_string($url) || $url === '') {
            return;
        }

        $download = Http::withToken($channel->access_token)->get($url);
        if (! $download->successful()) {
            return;
        }

        $ext = match (true) {
            is_string($mime) && str_contains($mime, 'jpeg') => 'jpg',
            is_string($mime) && str_contains($mime, 'png') => 'png',
            is_string($mime) && str_contains($mime, 'mp4') => 'mp4',
            is_string($mime) && str_contains($mime, 'webm') => 'webm',
            is_string($mime) && str_contains($mime, 'mpeg') => 'mp3',
            is_string($mime) && str_contains($mime, 'ogg') => 'ogg',
            is_string($mime) && str_contains($mime, 'pdf') => 'pdf',
            default => 'bin',
        };

        $storagePath = 'messaging/'.$channel->team_id.'/'.Str::uuid().'.'.$ext;
        Storage::disk('public')->put($storagePath, $download->body());

        $messageModel->attachments()->create([
            'type' => $type === 'document' ? 'file' : $type,
            'storage_path' => $storagePath,
            'mime_type' => is_string($mime) ? $mime : null,
            'payload' => ['id' => $mediaId, 'url' => $url],
        ]);
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function handleStatus(
        MessagingChannel $channel,
        array $status,
    ): void {
        $id = (string) ($status['id'] ?? '');
        $state = (string) ($status['status'] ?? '');
        if ($id === '' || $state === '') {
            return;
        }

        $message = MessagingMessage::query()
            ->where('messaging_channel_id', $channel->id)
            ->where('external_message_id', $id)
            ->first();

        if (! $message) {
            return;
        }

        $mapped = match ($state) {
            'sent' => MessagingMessageStatus::Sent,
            'delivered' => MessagingMessageStatus::Delivered,
            'read' => MessagingMessageStatus::Read,
            'failed' => MessagingMessageStatus::Failed,
            default => null,
        };

        if (! $mapped) {
            return;
        }

        $message->forceFill([
            'status' => $mapped,
            'read_at' => $mapped === MessagingMessageStatus::Read ? now() : $message->read_at,
            'error_message' => $mapped === MessagingMessageStatus::Failed ? json_encode($status['errors'] ?? $status) : $message->error_message,
        ])->save();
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
}
