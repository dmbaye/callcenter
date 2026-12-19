<?php

namespace App\Models;

use App\Enums\QaEvaluationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $team_id
 * @property int|null $call_recording_id
 * @property string|null $call_uniqueid
 * @property string|null $call_linkedid
 * @property int $agent_id
 * @property int $evaluator_id
 * @property string $scorecard_id
 * @property QaEvaluationStatus $status
 * @property string|null $total_score
 * @property bool|null $passed
 * @property bool $auto_failed
 * @property string|null $general_notes
 * @property string|null $dispute_reason
 * @property Carbon|null $submitted_at
 * @property Carbon|null $acknowledged_at
 * @property Carbon|null $failed_notified_at
 */
#[Fillable([
    'team_id',
    'call_recording_id',
    'call_uniqueid',
    'call_linkedid',
    'agent_id',
    'evaluator_id',
    'scorecard_id',
    'status',
    'total_score',
    'passed',
    'auto_failed',
    'general_notes',
    'dispute_reason',
    'submitted_at',
    'acknowledged_at',
    'failed_notified_at',
])]
class QaEvaluation extends Model
{
    use HasFactory;
    use HasUuids;

    protected function casts(): array
    {
        return [
            'status' => QaEvaluationStatus::class,
            'total_score' => 'decimal:2',
            'passed' => 'boolean',
            'auto_failed' => 'boolean',
            'submitted_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'failed_notified_at' => 'datetime',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function callRecording(): BelongsTo
    {
        return $this->belongsTo(CallRecording::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluator_id');
    }

    public function scorecard(): BelongsTo
    {
        return $this->belongsTo(QaScorecard::class, 'scorecard_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(QaEvaluationItem::class, 'evaluation_id');
    }

    public function isSubmitted(): bool
    {
        return $this->status !== QaEvaluationStatus::Draft;
    }

    public function isFailedNotation(): bool
    {
        return $this->auto_failed || $this->passed === false;
    }
}
