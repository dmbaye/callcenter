<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['team_id', 'crm_automation_id', 'crm_record_id', 'trigger', 'status', 'meta'])]
class CrmAutomationRun extends Model
{
    protected function casts(): array
    {
        return ['meta' => 'array'];
    }
}
