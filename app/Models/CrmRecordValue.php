<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'team_id',
    'crm_record_id',
    'crm_field_id',
    'value_string',
    'value_text',
    'value_number',
    'value_decimal',
    'value_boolean',
    'value_date',
    'value_datetime',
    'value_json',
])]
class CrmRecordValue extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'value_number' => 'integer',
            'value_decimal' => 'decimal:4',
            'value_boolean' => 'boolean',
            'value_date' => 'date:Y-m-d',
            'value_datetime' => 'datetime',
            'value_json' => 'array',
        ];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(CrmRecord::class, 'crm_record_id');
    }

    public function field(): BelongsTo
    {
        return $this->belongsTo(CrmField::class, 'crm_field_id');
    }

    public function getValueAttribute(): mixed
    {
        foreach (['value_string', 'value_text', 'value_number', 'value_decimal', 'value_boolean', 'value_date', 'value_datetime', 'value_json'] as $key) {
            $value = $this->getAttribute($key);
            if ($value !== null) {
                if ($key === 'value_date') {
                    return $value->format('Y-m-d');
                }
                if ($key === 'value_datetime') {
                    return $value->toIso8601String();
                }

                return $value;
            }
        }

        return null;
    }
}
