<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'team_id',
    'crm_object_id',
    'display_name',
    'primary_phone',
    'primary_email',
    'owner_id',
    'created_by',
])]
class CrmRecord extends Model
{
    use HasFactory, SoftDeletes;

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function object(): BelongsTo
    {
        return $this->belongsTo(CrmObject::class, 'crm_object_id');
    }

    public function values(): HasMany
    {
        return $this->hasMany(CrmRecordValue::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
