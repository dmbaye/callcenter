<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property int $team_id
 * @property string $evaluation_id
 * @property string $criterion_id
 * @property string|null $score_value
 * @property string|null $selected_option
 * @property string|null $comment
 * @property int|null $audio_timestamp_start
 * @property int|null $audio_timestamp_end
 */
#[Fillable([
    'team_id',
    'evaluation_id',
    'criterion_id',
    'score_value',
    'selected_option',
    'comment',
    'audio_timestamp_start',
    'audio_timestamp_end',
])]
class QaEvaluationItem extends Model
{
    use HasFactory;
    use HasUuids;

    protected function casts(): array
    {
        return [
            'score_value' => 'decimal:2',
            'audio_timestamp_start' => 'integer',
            'audio_timestamp_end' => 'integer',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(QaEvaluation::class, 'evaluation_id');
    }

    public function criterion(): BelongsTo
    {
        return $this->belongsTo(QaCriterion::class, 'criterion_id');
    }
}
