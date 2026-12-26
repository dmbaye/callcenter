<?php

namespace App\Jobs;

use App\Enums\MessagingDirection;
use App\Enums\MessagingMessageStatus;
use App\Models\MessagingMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;

class SendMessagingMessageJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 30, 60, 120];

    public int $timeout = 60;

    public function __construct(public int $messageId) {}

    public function handle(): void
    {
        $message = MessagingMessage::query()->with(['channel', 'conversation', 'attachments', 'replyTo'])->find($this->messageId);

        if (! $message || $message->direction !== MessagingDirection::Outbound) {
            return;
        }

        $channel = $message->channel;
        $conversation = $message->conversation;

        if (! $channel || ! $conversation || ! $channel->access_token) {
            $message->forceFill([
                'status' => MessagingMessageStatus::Failed,
                'error_message' => 'Missing channel access token.',
            ])->save();

            return;
        }

        $version = config('services.meta.graph_version', 'v23.0');
        $isWhatsApp = $channel->type?->value === 'whatsapp';
        $endpoint = $isWhatsApp
            ? "https://graph.facebook.com/{$version}/{$channel->external_id}/messages"
            : "https://graph.facebook.com/{$version}/me/messages";
        $lastResponse = null;
        $externalId = $message->external_message_id;
        $failed = null;

        $payloads = [];
        if (is_string($message->body) && trim($message->body) !== '') {
            $payloads[] = $isWhatsApp
                ? ['type' => 'text', 'text' => ['body' => $message->body]]
                : ['text' => $message->body];
        }

        foreach ($message->attachments as $attachment) {
            $url = $attachment->public_url ?: $attachment->url;
            if (! is_string($url) || $url === '') {
                continue;
            }

            $type = in_array($attachment->type, ['image', 'video', 'audio', 'file'], true) ? $attachment->type : 'file';
            if ($isWhatsApp) {
                $waType = $type === 'file' ? 'document' : $type;
                $payloads[] = [
                    'type' => $waType,
                    $waType => ['link' => $url],
                ];
            } else {
                $payloads[] = [
                    'attachment' => [
                        'type' => $type,
                        'payload' => ['url' => $url, 'is_reusable' => true],
                    ],
                ];
            }
        }

        if ($payloads === []) {
            $message->forceFill([
                'status' => MessagingMessageStatus::Failed,
                'error_message' => 'No sendable content.',
            ])->save();

            return;
        }

        try {
            foreach ($payloads as $payload) {
                $request = Http::timeout(20)->connectTimeout(10)->asJson();
                if ($isWhatsApp) {
                    $request = $request->withToken($channel->access_token);
                    $lastResponse = $request->post($endpoint, array_merge([
                        'messaging_product' => 'whatsapp',
                        'to' => $conversation->contact_external_id,
                    ], $payload));
                } else {
                    $lastResponse = $request->post($endpoint.'?access_token='.urlencode($channel->access_token), [
                        'messaging_type' => 'RESPONSE',
                        'recipient' => ['id' => $conversation->contact_external_id],
                        'message' => $payload,
                    ]);
                }

                if ($lastResponse->successful()) {
                    $externalId = $lastResponse->json('message_id') ?: $lastResponse->json('messages.0.id') ?: $externalId;
                } else {
                    $failed = mb_strimwidth((string) $lastResponse->body(), 0, 1000, '…');
                    break;
                }
            }
        } catch (\Throwable $e) {
            if ($this->attempts() < $this->tries) {
                $message->forceFill([
                    'status' => MessagingMessageStatus::Pending,
                    'error_message' => 'Temporary send failure: '.$e->getMessage(),
                ])->save();

                $this->release($this->backoff[$this->attempts() - 1] ?? 120);

                return;
            }

            $failed = mb_strimwidth($e->getMessage(), 0, 1000, '…');
        }

        if ($failed === null) {
            $message->forceFill([
                'status' => MessagingMessageStatus::Sent,
                'external_message_id' => $externalId,
                'error_message' => null,
            ])->save();

            return;
        }

        $message->forceFill([
            'status' => MessagingMessageStatus::Failed,
            'error_message' => $failed,
            'external_message_id' => $externalId,
        ])->save();
    }

    public function failed(\Throwable $exception): void
    {
        $message = MessagingMessage::query()->find($this->messageId);
        if (! $message || $message->status !== MessagingMessageStatus::Pending) {
            return;
        }

        $message->forceFill([
            'status' => MessagingMessageStatus::Failed,
            'error_message' => mb_strimwidth($exception->getMessage(), 0, 1000, '…'),
        ])->save();
    }
}
