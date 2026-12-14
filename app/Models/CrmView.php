<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['team_id', 'crm_object_id', 'user_id', 'is_shared', 'name', 'config'])]
class CrmView extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['config' => 'array', 'is_shared' => 'boolean'];
    }
}
