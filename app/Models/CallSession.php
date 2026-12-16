<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'team_id',
    'linkedid',
    'uniqueid',
    'direction',
    'status',
    'disposition',
    'hangup_reason',
    'queue_name',
    'campaign_id',
    'agent_user_id',
    'agent_extension',
    'caller',
    'callee',
    'caller_name',
    'started_at',
    'answered_at',
    'ended_at',
    'ring_seconds',
    'talk_seconds',
    'hold_seconds',
    'acw_seconds',
    'duration_seconds',
    'is_answered',
    'is_abandoned',
    'within_service_level',
    'call_outcome_id',
    'outcome',
    'meta',
])]
class CallSession extends Model
{
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'answered_at' => 'datetime',
            'ended_at' => 'datetime',
            'ring_seconds' => 'integer',
            'talk_seconds' => 'integer',
            'hold_seconds' => 'integer',
            'acw_seconds' => 'integer',
            'duration_seconds' => 'integer',
            'is_answered' => 'boolean',
            'is_abandoned' => 'boolean',
            'within_service_level' => 'boolean',
            'meta' => 'array',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_user_id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function callOutcome(): BelongsTo
    {
        return $this->belongsTo(CallOutcome::class);
    }
}
