<?php

namespace App\Services\Crm;

use App\Models\CrmField;
use App\Models\CrmObject;
use App\Models\Team;
use Illuminate\Support\Str;

class CrmSchemaService
{
    public function ensureDefaultObject(Team $team): CrmObject
    {
        $object = $team->crmObjects()->where('slug', 'contacts')->first();
        if ($object) {
            return $object;
        }

        $object = CrmObject::query()->create([
            'team_id' => $team->id,
            'name' => 'Contacts',
            'slug' => 'contacts',
            'singular_name' => 'Contact',
            'plural_name' => 'Contacts',
            'icon' => 'user',
            'description' => 'Contacts clients',
            'is_system' => true,
            'is_active' => true,
        ]);

        $fields = [
            ['name' => 'Nom complet', 'slug' => 'name', 'type' => CrmField::TYPE_TEXT, 'is_required' => true, 'is_searchable' => true, 'show_in_list' => true],
            ['name' => 'Téléphone', 'slug' => 'phone', 'type' => CrmField::TYPE_PHONE, 'is_required' => false, 'is_searchable' => true, 'show_in_list' => true],
            ['name' => 'Email', 'slug' => 'email', 'type' => CrmField::TYPE_EMAIL, 'is_required' => false, 'is_searchable' => true, 'show_in_list' => true],
            ['name' => 'Notes', 'slug' => 'notes', 'type' => CrmField::TYPE_TEXTAREA, 'is_required' => false, 'is_searchable' => false, 'show_in_list' => false],
        ];

        foreach ($fields as $index => $field) {
            CrmField::query()->create([
                'team_id' => $team->id,
                'crm_object_id' => $object->id,
                'name' => $field['name'],
                'slug' => $field['slug'],
                'type' => $field['type'],
                'label' => $field['name'],
                'is_required' => $field['is_required'],
                'is_unique' => false,
                'is_searchable' => $field['is_searchable'],
                'is_active' => true,
                'show_in_list' => $field['show_in_list'],
                'sort_order' => $index,
            ]);
        }

        return $object;
    }

    public function slugify(string $name): string
    {
        $slug = Str::slug($name, '_');

        return $slug !== '' ? $slug : 'field';
    }
}
