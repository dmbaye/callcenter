<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'team_id',
    'occurred_at',
    'call_id',
    'queue_name',
    'agent',
    'agent_user_id',
    'event',
    'data1',
    'data2',
    'data3',
    'data4',
    'data5',
    'hold_seconds',
    'talk_seconds',
    'position',
    'source_hash',
    'meta',
])]
class QueueEvent extends Model
{
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'hold_seconds' => 'integer',
            'talk_seconds' => 'integer',
            'position' => 'integer',
            'meta' => 'array',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function agentUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_user_id');
    }
}
