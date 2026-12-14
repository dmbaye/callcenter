<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['team_id', 'crm_object_id', 'role', 'can_view', 'can_records', 'can_configure', 'can_export'])]
class CrmObjectPermission extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'can_view' => 'boolean',
            'can_records' => 'boolean',
            'can_configure' => 'boolean',
            'can_export' => 'boolean',
        ];
    }

    public function object(): BelongsTo
    {
        return $this->belongsTo(CrmObject::class, 'crm_object_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
