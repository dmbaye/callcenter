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
        $this->ensureDefaultObjects($team);

        return $team->crmObjects()->where('slug', 'contacts')->firstOrFail();
    }

    public function ensureDefaultObjects(Team $team): void
    {
        $this->ensureObject($team, 'contacts', [
            'name' => 'Contacts',
            'singular_name' => 'Contact',
            'plural_name' => 'Contacts',
            'icon' => 'user',
            'description' => 'Contacts clients',
        ], [
            ['name' => 'Nom complet', 'slug' => 'name', 'type' => CrmField::TYPE_TEXT, 'is_required' => true, 'is_searchable' => true, 'show_in_list' => true],
            ['name' => 'Téléphone', 'slug' => 'phone', 'type' => CrmField::TYPE_PHONE, 'is_required' => false, 'is_searchable' => true, 'show_in_list' => true],
            ['name' => 'Email', 'slug' => 'email', 'type' => CrmField::TYPE_EMAIL, 'is_required' => false, 'is_searchable' => true, 'show_in_list' => true],
            ['name' => 'Notes', 'slug' => 'notes', 'type' => CrmField::TYPE_TEXTAREA, 'is_required' => false, 'is_searchable' => false, 'show_in_list' => false],
        ]);

        $this->ensureObject($team, 'companies', [
            'name' => 'Entreprises',
            'singular_name' => 'Entreprise',
            'plural_name' => 'Entreprises',
            'icon' => 'building',
            'description' => 'Comptes et entreprises',
        ], [
            ['name' => 'Nom', 'slug' => 'name', 'type' => CrmField::TYPE_TEXT, 'is_required' => true, 'is_searchable' => true, 'show_in_list' => true],
            ['name' => 'Téléphone', 'slug' => 'phone', 'type' => CrmField::TYPE_PHONE, 'is_required' => false, 'is_searchable' => true, 'show_in_list' => true],
            ['name' => 'Email', 'slug' => 'email', 'type' => CrmField::TYPE_EMAIL, 'is_required' => false, 'is_searchable' => true, 'show_in_list' => true],
            ['name' => 'Site web', 'slug' => 'website', 'type' => CrmField::TYPE_URL, 'is_required' => false, 'is_searchable' => false, 'show_in_list' => true],
            ['name' => 'Notes', 'slug' => 'notes', 'type' => CrmField::TYPE_TEXTAREA, 'is_required' => false, 'is_searchable' => false, 'show_in_list' => false],
        ]);

        $this->ensureObject($team, 'deals', [
            'name' => 'Opportunités',
            'singular_name' => 'Opportunité',
            'plural_name' => 'Opportunités',
            'icon' => 'briefcase',
            'description' => 'Opportunités commerciales',
        ], [
            ['name' => 'Titre', 'slug' => 'name', 'type' => CrmField::TYPE_TEXT, 'is_required' => true, 'is_searchable' => true, 'show_in_list' => true],
            ['name' => 'Montant', 'slug' => 'amount', 'type' => CrmField::TYPE_CURRENCY, 'is_required' => false, 'is_searchable' => false, 'show_in_list' => true],
            ['name' => 'Étape', 'slug' => 'stage', 'type' => CrmField::TYPE_SELECT, 'is_required' => false, 'is_searchable' => false, 'show_in_list' => true, 'config' => ['options' => ['Nouveau', 'Qualifié', 'Proposition', 'Gagné', 'Perdu']]],
            ['name' => 'Date de clôture', 'slug' => 'close_date', 'type' => CrmField::TYPE_DATE, 'is_required' => false, 'is_searchable' => false, 'show_in_list' => true],
            ['name' => 'Notes', 'slug' => 'notes', 'type' => CrmField::TYPE_TEXTAREA, 'is_required' => false, 'is_searchable' => false, 'show_in_list' => false],
        ]);

        $this->ensureObject($team, 'tasks', [
            'name' => 'Tâches',
            'singular_name' => 'Tâche',
            'plural_name' => 'Tâches',
            'icon' => 'check-square',
            'description' => 'Tâches et suivis',
        ], [
            ['name' => 'Titre', 'slug' => 'title', 'type' => CrmField::TYPE_TEXT, 'is_required' => true, 'is_searchable' => true, 'show_in_list' => true],
            ['name' => 'Échéance', 'slug' => 'due_date', 'type' => CrmField::TYPE_DATE, 'is_required' => false, 'is_searchable' => false, 'show_in_list' => true],
            ['name' => 'Statut', 'slug' => 'status', 'type' => CrmField::TYPE_SELECT, 'is_required' => false, 'is_searchable' => false, 'show_in_list' => true, 'config' => ['options' => ['À faire', 'En cours', 'Terminé']]],
            ['name' => 'Priorité', 'slug' => 'priority', 'type' => CrmField::TYPE_SELECT, 'is_required' => false, 'is_searchable' => false, 'show_in_list' => true, 'config' => ['options' => ['Basse', 'Moyenne', 'Haute']]],
            ['name' => 'Notes', 'slug' => 'notes', 'type' => CrmField::TYPE_TEXTAREA, 'is_required' => false, 'is_searchable' => false, 'show_in_list' => false],
        ]);

        $this->ensureObject($team, 'notes', [
            'name' => 'Notes',
            'singular_name' => 'Note',
            'plural_name' => 'Notes',
            'icon' => 'file-text',
            'description' => 'Notes internes',
        ], [
            ['name' => 'Titre', 'slug' => 'title', 'type' => CrmField::TYPE_TEXT, 'is_required' => true, 'is_searchable' => true, 'show_in_list' => true],
            ['name' => 'Contenu', 'slug' => 'content', 'type' => CrmField::TYPE_TEXTAREA, 'is_required' => false, 'is_searchable' => true, 'show_in_list' => false],
        ]);
    }

    /**
     * @param  array{name:string,singular_name:string,plural_name:string,icon:string,description:string}  $objectData
     * @param  array<int, array{name:string,slug:string,type:string,is_required:bool,is_searchable:bool,show_in_list:bool,config?:array<string,mixed>}>  $fields
     */
    private function ensureObject(Team $team, string $slug, array $objectData, array $fields): CrmObject
    {
        $object = $team->crmObjects()->where('slug', $slug)->first();
        if (! $object) {
            $object = CrmObject::query()->create([
                'team_id' => $team->id,
                'slug' => $slug,
                'is_system' => true,
                'is_active' => true,
                ...$objectData,
            ]);
        }

        foreach ($fields as $index => $field) {
            CrmField::query()->firstOrCreate(
                [
                    'team_id' => $team->id,
                    'crm_object_id' => $object->id,
                    'slug' => $field['slug'],
                ],
                [
                    'name' => $field['name'],
                    'type' => $field['type'],
                    'label' => $field['name'],
                    'is_required' => $field['is_required'],
                    'is_unique' => false,
                    'is_searchable' => $field['is_searchable'],
                    'is_active' => true,
                    'show_in_list' => $field['show_in_list'],
                    'sort_order' => $index,
                    'config' => $field['config'] ?? null,
                ],
            );
        }

        return $object;
    }

    public function slugify(string $name): string
    {
        $slug = Str::slug($name, '_');

        return $slug !== '' ? $slug : 'field';
    }
}
