<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property int $team_id
 * @property string $scorecard_id
 * @property string $name
 * @property string|null $description
 * @property string $weight_percent
 * @property int $sort_order
 */
#[Fillable([
    'team_id',
    'scorecard_id',
    'name',
    'description',
    'weight_percent',
    'sort_order',
])]
class QaTopic extends Model
{
    use HasFactory;
    use HasUuids;

    protected function casts(): array
    {
        return [
            'weight_percent' => 'decimal:2',
            'sort_order' => 'integer',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function scorecard(): BelongsTo
    {
        return $this->belongsTo(QaScorecard::class, 'scorecard_id');
    }

    public function criteria(): HasMany
    {
        return $this->hasMany(QaCriterion::class, 'topic_id')->orderBy('sort_order');
    }
}
