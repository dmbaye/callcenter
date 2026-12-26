<?php

namespace App\Services\Messaging;

use App\Enums\MessagingDirection;
use App\Enums\MessagingMessageStatus;
use App\Jobs\SendMessagingMessageJob;
use App\Models\MessagingConversation;
use App\Models\MessagingMessage;
use App\Services\QueueOpeningHours;
use Illuminate\Support\Carbon;

class MessagingAutoReplyService
{
    public function __construct(private QueueOpeningHours $openingHours) {}

    public function maybeReply(MessagingMessage $inboundMessage): void
    {
        if ($inboundMessage->direction !== MessagingDirection::Inbound) {
            return;
        }

        $conversation = $inboundMessage->relationLoaded('conversation')
            ? $inboundMessage->conversation
            : $inboundMessage->conversation()->first();
        if (! $conversation instanceof MessagingConversation) {
            return;
        }

        $team = $conversation->team()->first();
        if (! $team || ! $team->messaging_auto_reply_enabled || ! $team->messaging_hours_queue_id) {
            return;
        }

        $queue = $team->messagingHoursQueue()->with(['hours', 'closures'])->first();
        if (! $queue) {
            return;
        }

        $status = $this->openingHours->status($queue, Carbon::now());
        if (($status['open'] ?? false) === true) {
            return;
        }

        $reason = (string) ($status['reason'] ?? 'closed');
        $body = match ($reason) {
            'emergency' => $team->messaging_emergency_message,
            'holiday' => $team->messaging_holiday_message,
            default => $team->messaging_closed_message,
        };

        $body = is_string($body) ? trim($body) : '';
        if ($body === '') {
            return;
        }

        $cooldownHours = max(0, (int) ($team->messaging_auto_reply_cooldown_hours ?? 12));
        if ($cooldownHours > 0) {
            $recentAutoReply = $conversation->messages()
                ->where('direction', MessagingDirection::Outbound)
                ->where('sender_type', 'system')
                ->where('created_at', '>=', now()->subHours($cooldownHours))
                ->where('payload->auto_reply_reason', $reason)
                ->exists();

            if ($recentAutoReply) {
                return;
            }
        }

        $message = $conversation->messages()->create([
            'team_id' => $conversation->team_id,
            'messaging_channel_id' => $conversation->messaging_channel_id,
            'direction' => MessagingDirection::Outbound,
            'sender_type' => 'system',
            'sender_user_id' => null,
            'body' => $body,
            'payload' => [
                'auto_reply' => true,
                'auto_reply_reason' => $reason,
            ],
            'status' => MessagingMessageStatus::Pending,
            'sent_at' => now(),
        ]);

        $conversation->forceFill([
            'last_message_at' => now(),
            'last_message_preview' => mb_strimwidth($body, 0, 160, '…'),
        ])->save();

        SendMessagingMessageJob::dispatch($message->id)->afterCommit();
    }
}
