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
 * @property string $name
 * @property string|null $description
 * @property int $version
 * @property string $pass_threshold
 * @property bool $notify_supervisor_on_autofail
 * @property bool $is_active
 */
#[Fillable([
    'team_id',
    'name',
    'description',
    'version',
    'pass_threshold',
    'notify_supervisor_on_autofail',
    'is_active',
])]
class QaScorecard extends Model
{
    use HasFactory;
    use HasUuids;

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'pass_threshold' => 'decimal:2',
            'notify_supervisor_on_autofail' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function topics(): HasMany
    {
        return $this->hasMany(QaTopic::class, 'scorecard_id')->orderBy('sort_order');
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(QaEvaluation::class, 'scorecard_id');
    }
}
