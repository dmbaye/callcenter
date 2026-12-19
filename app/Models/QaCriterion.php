<?php

namespace App\Models;

use App\Enums\QaCriterionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property int $team_id
 * @property string $topic_id
 * @property string $label
 * @property string|null $help_text
 * @property QaCriterionType $type
 * @property array<int, array{label:string,points:float|int|string}>|null $options_json
 * @property string $max_points
 * @property bool $is_auto_fail
 * @property int $sort_order
 */
#[Fillable([
    'team_id',
    'topic_id',
    'label',
    'help_text',
    'type',
    'options_json',
    'max_points',
    'is_auto_fail',
    'sort_order',
])]
class QaCriterion extends Model
{
    use HasFactory;
    use HasUuids;

    protected function casts(): array
    {
        return [
            'type' => QaCriterionType::class,
            'options_json' => 'array',
            'max_points' => 'decimal:2',
            'is_auto_fail' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(QaTopic::class, 'topic_id');
    }

    public function evaluationItems(): HasMany
    {
        return $this->hasMany(QaEvaluationItem::class, 'criterion_id');
    }
}
