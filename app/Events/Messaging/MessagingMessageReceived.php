<?php

namespace App\Events\Messaging;

use App\Models\MessagingMessage;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessagingMessageReceived implements ShouldBroadcastNow
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public MessagingMessage $message) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('team.'.$this->message->team_id.'.inbox')];
    }

    public function broadcastAs(): string
    {
        return 'messaging.message.received';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'conversation_id' => $this->message->messaging_conversation_id,
            'message_id' => $this->message->id,
            'direction' => $this->message->direction->value,
            'body' => $this->message->body,
            'sent_at' => $this->message->sent_at?->toIso8601String(),
        ];
    }
}
