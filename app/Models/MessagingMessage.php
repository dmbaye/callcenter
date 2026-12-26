<?php

namespace App\Models;

use App\Enums\MessagingDirection;
use App\Enums\MessagingMessageStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'team_id',
    'messaging_conversation_id',
    'messaging_channel_id',
    'direction',
    'external_message_id',
    'sender_type',
    'sender_user_id',
    'reply_to_message_id',
    'body',
    'payload',
    'status',
    'sent_at',
    'read_at',
    'error_message',
])]
class MessagingMessage extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'direction' => MessagingDirection::class,
            'status' => MessagingMessageStatus::class,
            'payload' => 'array',
            'sent_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(MessagingConversation::class, 'messaging_conversation_id');
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(MessagingChannel::class, 'messaging_channel_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(MessagingAttachment::class);
    }

    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_message_id');
    }
}
