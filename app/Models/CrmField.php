<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'team_id',
    'crm_object_id',
    'name',
    'slug',
    'type',
    'label',
    'description',
    'is_required',
    'is_unique',
    'is_searchable',
    'is_active',
    'show_in_list',
    'sort_order',
    'config',
    'validation',
])]
class CrmField extends Model
{
    use HasFactory;

    public const TYPE_TEXT = 'text';

    public const TYPE_TEXTAREA = 'textarea';

    public const TYPE_NUMBER = 'number';

    public const TYPE_DECIMAL = 'decimal';

    public const TYPE_PHONE = 'phone';

    public const TYPE_EMAIL = 'email';

    public const TYPE_DATE = 'date';

    public const TYPE_DATETIME = 'datetime';

    public const TYPE_SELECT = 'select';

    public const TYPE_CHECKBOX = 'checkbox';

    public const TYPE_CURRENCY = 'currency';

    public const TYPE_URL = 'url';

    public const TYPE_IMAGE = 'image';

    public const TYPE_BOOLEAN = 'boolean';

    public const TYPE_PICKLIST = 'picklist';

    public const TYPE_MULTISELECT = 'multiselect';

    public const TYPES = [
        self::TYPE_TEXT,
        self::TYPE_TEXTAREA,
        self::TYPE_NUMBER,
        self::TYPE_DECIMAL,
        self::TYPE_CURRENCY,
        self::TYPE_PHONE,
        self::TYPE_EMAIL,
        self::TYPE_URL,
        self::TYPE_IMAGE,
        self::TYPE_DATE,
        self::TYPE_DATETIME,
        self::TYPE_SELECT,
        self::TYPE_PICKLIST,
        self::TYPE_MULTISELECT,
        self::TYPE_CHECKBOX,
        self::TYPE_BOOLEAN,
    ];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'is_unique' => 'boolean',
            'is_searchable' => 'boolean',
            'is_active' => 'boolean',
            'show_in_list' => 'boolean',
            'sort_order' => 'integer',
            'config' => 'array',
            'validation' => 'array',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function object(): BelongsTo
    {
        return $this->belongsTo(CrmObject::class, 'crm_object_id');
    }

    public function options(): HasMany
    {
        return $this->hasMany(CrmFieldOption::class)->orderBy('sort_order');
    }
}
