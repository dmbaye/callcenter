<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmField;
use App\Models\CrmObject;
use App\Models\Team;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\CrmAudit;
use App\Services\Crm\CrmSchemaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CrmFieldsController extends Controller
{
    public function store(Request $request, Team $currentTeam, CrmObject $object, CrmSchemaService $schema): RedirectResponse
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'configure'), 403);
        abort_unless($object->team_id === $currentTeam->id, 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'type' => ['required', 'string', Rule::in(CrmField::TYPES)],
            'is_required' => ['boolean'],
            'is_unique' => ['boolean'],
            'is_searchable' => ['boolean'],
            'show_in_list' => ['boolean'],
            'options' => ['nullable', 'array'],
            'options.*' => ['string', 'max:80'],
            'visible_when' => ['nullable', 'string', 'max:120'],
            'section' => ['nullable', 'string', 'max:60'],
        ]);

        $slug = $schema->slugify($data['name']);
        $base = $slug;
        $i = 2;
        while ($object->fields()->where('slug', $slug)->exists()) {
            $slug = $base.'_'.$i++;
        }

        $config = [];
        $visibleWhen = $this->parseVisibleWhen($data['visible_when'] ?? null);
        if ($visibleWhen) {
            $config['visible_when'] = $visibleWhen;
        }
        if (! empty($data['section'])) {
            $config['section'] = trim((string) $data['section']);
        }
        $config = $config ?: null;

        $field = $object->fields()->create([
            'team_id' => $currentTeam->id,
            'name' => $data['name'],
            'slug' => $slug,
            'type' => $data['type'],
            'label' => $data['name'],
            'is_required' => (bool) ($data['is_required'] ?? false),
            'is_unique' => (bool) ($data['is_unique'] ?? false),
            'is_searchable' => (bool) ($data['is_searchable'] ?? false),
            'show_in_list' => (bool) ($data['show_in_list'] ?? true),
            'sort_order' => ((int) $object->fields()->max('sort_order')) + 1,
            'config' => $config,
        ]);

        foreach (array_values(array_filter(array_map('trim', $data['options'] ?? []))) as $i => $option) {
            $field->options()->create([
                'label' => $option,
                'value' => Str::slug($option, '_') ?: 'option_'.($i + 1),
                'sort_order' => $i,
            ]);
        }

        return back();
    }

    public function update(Request $request, Team $currentTeam, CrmObject $object, CrmField $field): RedirectResponse
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'configure'), 403);
        abort_unless($object->team_id === $currentTeam->id && $field->crm_object_id === $object->id, 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'is_required' => ['boolean'],
            'is_unique' => ['boolean'],
            'is_searchable' => ['boolean'],
            'show_in_list' => ['boolean'],
            'options' => ['nullable', 'array'],
            'options.*' => ['string', 'max:80'],
            'visible_when' => ['nullable', 'string', 'max:120'],
            'section' => ['nullable', 'string', 'max:60'],
        ]);

        $config = $field->config ?? [];
        if (array_key_exists('visible_when', $data)) {
            unset($config['visible_when']);
            $visibleWhen = $this->parseVisibleWhen($data['visible_when'] ?? null);
            if ($visibleWhen) {
                $config['visible_when'] = $visibleWhen;
            }
        }
        if (array_key_exists('section', $data)) {
            $section = trim((string) ($data['section'] ?? ''));
            if ($section !== '') {
                $config['section'] = $section;
            } else {
                unset($config['section']);
            }
        }

        $field->update([
            'name' => $data['name'],
            'label' => $data['name'],
            'is_required' => (bool) ($data['is_required'] ?? false),
            'is_unique' => (bool) ($data['is_unique'] ?? false),
            'is_searchable' => (bool) ($data['is_searchable'] ?? false),
            'show_in_list' => (bool) ($data['show_in_list'] ?? false),
            'config' => $config ?: null,
        ]);

        if (array_key_exists('options', $data)) {
            $field->options()->delete();
            foreach (array_values(array_filter(array_map('trim', $data['options'] ?? []))) as $i => $option) {
                $field->options()->create([
                    'label' => $option,
                    'value' => Str::slug($option, '_') ?: 'option_'.($i + 1),
                    'sort_order' => $i,
                ]);
            }
        }

        CrmAudit::log($currentTeam->id, $request->user()->id, 'field.updated', 'crm_field', $field->id, ['object' => $object->slug, 'field' => $field->slug]);

        CrmAudit::log($currentTeam->id, $request->user()->id, 'field.created', 'crm_field', $field->id, ['object' => $object->slug, 'field' => $field->slug]);

        return back();
    }

    public function reorder(Request $request, Team $currentTeam, CrmObject $object): RedirectResponse
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'configure'), 403);
        abort_unless($object->team_id === $currentTeam->id, 404);

        $data = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer'],
        ]);

        foreach (array_values($data['ids']) as $index => $id) {
            $object->fields()->where('id', $id)->update(['sort_order' => $index]);
        }

        return back();
    }

    /**
     * @return array<string, string>|null
     */
    private function parseVisibleWhen(?string $rule): ?array
    {
        $rule = trim((string) $rule);
        if ($rule === '') {
            return null;
        }
        if (str_contains($rule, '!=')) {
            [$field, $value] = array_map('trim', explode('!=', $rule, 2));

            return $field !== '' ? ['field' => $field, 'not_equals' => $value] : null;
        }
        if (str_contains($rule, '=')) {
            [$field, $value] = array_map('trim', explode('=', $rule, 2));

            return $field !== '' ? ['field' => $field, 'equals' => $value] : null;
        }
        if (str_ends_with($rule, '?present')) {
            $field = trim(substr($rule, 0, -8));

            return $field !== '' ? ['field' => $field, 'present' => '1'] : null;
        }

        return null;
    }

    public function destroy(Request $request, Team $currentTeam, CrmObject $object, CrmField $field): RedirectResponse
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'configure'), 403);
        abort_unless($object->team_id === $currentTeam->id && $field->crm_object_id === $object->id, 404);

        $field->delete();
        CrmAudit::log($currentTeam->id, $request->user()->id, 'field.deleted', 'crm_field', $field->id, ['object' => $object->slug, 'field' => $field->slug]);

        return back();
    }
}
