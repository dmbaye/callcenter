<?php

namespace App\Models;

use App\Enums\MessagingChannelType;
use App\Enums\MessagingProvider;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'team_id',
    'provider',
    'type',
    'name',
    'external_id',
    'access_token',
    'refresh_token',
    'token_expires_at',
    'webhook_secret',
    'settings',
    'status',
    'last_synced_at',
])]
class MessagingChannel extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'provider' => MessagingProvider::class,
            'type' => MessagingChannelType::class,
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'settings' => 'array',
            'token_expires_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(MessagingConversation::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(MessagingMessage::class);
    }
}
