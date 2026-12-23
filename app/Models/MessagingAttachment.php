<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'messaging_message_id',
    'type',
    'url',
    'storage_path',
    'mime_type',
    'size',
    'payload',
])]
class MessagingAttachment extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'size' => 'integer',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(MessagingMessage::class, 'messaging_message_id');
    }

    public function getPublicUrlAttribute(): ?string
    {
        if ($this->storage_path) {
            return Storage::disk('public')->url($this->storage_path);
        }

        return $this->url;
    }

    protected $appends = ['public_url'];
}
