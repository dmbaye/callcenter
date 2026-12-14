<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['team_id', 'crm_relationship_id', 'from_record_id', 'to_record_id'])]
class CrmRecordRelation extends Model
{
    use HasFactory;

    public function relationship(): BelongsTo
    {
        return $this->belongsTo(CrmRelationship::class, 'crm_relationship_id');
    }

    public function fromRecord(): BelongsTo
    {
        return $this->belongsTo(CrmRecord::class, 'from_record_id');
    }

    public function toRecord(): BelongsTo
    {
        return $this->belongsTo(CrmRecord::class, 'to_record_id');
    }
}
