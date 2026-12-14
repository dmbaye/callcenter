<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['team_id', 'from_object_id', 'to_object_id', 'name', 'from_label', 'to_label'])]
class CrmRelationship extends Model
{
    use HasFactory;

    public function fromObject(): BelongsTo
    {
        return $this->belongsTo(CrmObject::class, 'from_object_id');
    }

    public function toObject(): BelongsTo
    {
        return $this->belongsTo(CrmObject::class, 'to_object_id');
    }
}
