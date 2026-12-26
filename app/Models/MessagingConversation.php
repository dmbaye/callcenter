<?php

namespace App\Models;

use App\Enums\MessagingConversationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'team_id',
    'messaging_channel_id',
    'crm_record_id',
    'external_conversation_id',
    'contact_external_id',
    'contact_name',
    'contact_handle',
    'assigned_to_user_id',
    'status',
    'outcome',
    'outcome_note',
    'closed_at',
    'last_message_at',
    'last_message_preview',
    'unread_count',
    'metadata',
])]
class MessagingConversation extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => MessagingConversationStatus::class,
            'last_message_at' => 'datetime',
            'closed_at' => 'datetime',
            'metadata' => 'array',
            'unread_count' => 'integer',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(MessagingChannel::class, 'messaging_channel_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }

    public function crmRecord(): BelongsTo
    {
        return $this->belongsTo(CrmRecord::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(MessagingMessage::class);
    }
}
