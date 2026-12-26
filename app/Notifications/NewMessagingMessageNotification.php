<?php

namespace App\Notifications;

use App\Models\MessagingMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class NewMessagingMessageNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $messageId,
        public int $teamId,
        public int $conversationId,
        public string $conversationUrl,
        public string $senderName,
        public string $channelName,
        public string $preview,
    ) {}

    public static function fromMessage(MessagingMessage $message): self
    {
        $message->loadMissing(['conversation:id,team_id,contact_name,contact_handle', 'conversation.channel:id,team_id']);

        $name = $message->conversation?->contact_name
            ?: $message->conversation?->contact_handle
            ?: __('Contact');

        $team = $message->conversation?->team;
        $teamSlug = $team?->slug ?? $message->team?->slug;

        return new self(
            messageId: $message->id,
            teamId: (int) $message->team_id,
            conversationId: (int) $message->messaging_conversation_id,
            conversationUrl: $teamSlug ? '/'.$teamSlug.'/messaging/inbox?conversation='.$message->messaging_conversation_id : '/dashboard',
            senderName: $name,
            preview: mb_strimwidth((string) ($message->body ?? '[attachment]'), 0, 120, '…'),
        );
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'new_messaging_message',
            'message_id' => $this->messageId,
            'team_id' => $this->teamId,
            'conversation_id' => $this->conversationId,
            'url' => $this->conversationUrl,
            'sender_name' => $this->senderName,
            'channel_name' => $this->channelName,
            'title' => __('New :channel message', ['channel' => $this->channelName]),
            'message' => __('New :channel message from :name: :preview', ['channel' => $this->channelName, 'name' => $this->senderName, 'preview' => $this->preview]),
        ];
    }
}
