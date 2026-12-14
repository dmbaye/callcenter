<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['team_id', 'crm_object_id', 'name', 'trigger', 'action', 'config', 'is_active'])]
class CrmAutomation extends Model
{
    protected function casts(): array
    {
        return ['config' => 'array', 'is_active' => 'boolean'];
    }

    public function object(): BelongsTo
    {
        return $this->belongsTo(CrmObject::class, 'crm_object_id');
    }
}
