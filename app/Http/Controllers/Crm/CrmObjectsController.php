<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\CallOutcome;
use App\Models\CrmActivity;
use App\Models\CrmAuditLog;
use App\Models\CrmAutomation;
use App\Models\CrmAutomationRun;
use App\Models\CrmField;
use App\Models\CrmObject;
use App\Models\CrmRecord;
use App\Models\CrmRecordRelation;
use App\Models\CrmRecordValue;
use App\Models\CrmRelationship;
use App\Models\Team;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\CrmAudit;
use App\Services\Crm\CrmSchemaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CrmObjectsController extends Controller
{
    public function dashboard(Request $request, Team $currentTeam): Response
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'view'), 403);

        $range = (string) $request->query('range', '30d');
        $now = now();
        $end = $now->copy()->endOfDay();
        $start = match ($range) {
            'today' => $now->copy()->startOfDay(),
            '7d' => $now->copy()->subDays(6)->startOfDay(),
            'custom' => $request->date('from')?->startOfDay() ?? $now->copy()->subDays(29)->startOfDay(),
            default => $now->copy()->subDays(29)->startOfDay(),
        };
        if ($range === 'custom' && $request->date('to')) {
            $end = $request->date('to')->endOfDay();
        }
        $days = max(1, (int) $start->diffInDays($end) + 1);
        $prevEnd = $start->copy()->subSecond();
        $prevStart = $prevEnd->copy()->subDays($days - 1)->startOfDay();

        $objects = $currentTeam->crmObjects()->withCount('records')->orderBy('name')->get();

        $callsInPeriod = CallOutcome::query()->where('team_id', $currentTeam->id)->whereBetween('started_at', [$start, $end])->count();
        $callsPrev = CallOutcome::query()->where('team_id', $currentTeam->id)->whereBetween('started_at', [$prevStart, $prevEnd])->count();

        $contactObject = $objects->firstWhere('slug', 'contacts') ?? $objects->first();
        $newContacts = $contactObject
            ? CrmRecord::query()->where('team_id', $currentTeam->id)->where('crm_object_id', $contactObject->id)->whereBetween('created_at', [$start, $end])->count()
            : 0;
        $newContactsPrev = $contactObject
            ? CrmRecord::query()->where('team_id', $currentTeam->id)->where('crm_object_id', $contactObject->id)->whereBetween('created_at', [$prevStart, $prevEnd])->count()
            : 0;

        $opportunityObject = $objects->first(fn ($o) => in_array($o->slug, ['opportunities', 'opportunites', 'deals'], true));
        $activeOpportunities = $opportunityObject
            ? CrmRecord::query()->where('team_id', $currentTeam->id)->where('crm_object_id', $opportunityObject->id)->count()
            : CrmRecord::query()->where('team_id', $currentTeam->id)->whereBetween('created_at', [$start, $end])->count();
        $activeOpportunitiesPrev = $opportunityObject
            ? CrmRecord::query()->where('team_id', $currentTeam->id)->where('crm_object_id', $opportunityObject->id)->whereBetween('created_at', [$prevStart, $prevEnd])->count()
            : CrmRecord::query()->where('team_id', $currentTeam->id)->whereBetween('created_at', [$prevStart, $prevEnd])->count();

        $successOutcomes = ['resolved', 'sale'];
        $successfulOutcomes = CallOutcome::query()->where('team_id', $currentTeam->id)->whereIn('outcome', $successOutcomes)->whereBetween('started_at', [$start, $end])->count();
        $successfulOutcomesPrev = CallOutcome::query()->where('team_id', $currentTeam->id)->whereIn('outcome', $successOutcomes)->whereBetween('started_at', [$prevStart, $prevEnd])->count();

        $seriesDays = collect();
        $cursor = $start->copy()->startOfDay();
        $limitDays = min($days, 31);
        for ($i = 0; $i < $limitDays; $i++) {
            $day = $cursor->copy()->addDays($i);
            $seriesDays->push($day->toDateString());
        }
        $callsByDay = CallOutcome::query()
            ->where('team_id', $currentTeam->id)
            ->whereBetween('started_at', [$start, $end])
            ->selectRaw('DATE(started_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');
        $contactsByDay = $contactObject
            ? CrmRecord::query()->where('team_id', $currentTeam->id)->where('crm_object_id', $contactObject->id)->whereBetween('created_at', [$start, $end])
                ->selectRaw('DATE(created_at) as day, COUNT(*) as total')->groupBy('day')->pluck('total', 'day')
            : collect();
        $series = $seriesDays->map(fn ($day) => [
            'date' => $day,
            'calls' => (int) ($callsByDay[$day] ?? 0),
            'contacts' => (int) ($contactsByDay[$day] ?? 0),
        ])->values();

        $pipeline = null;
        if ($opportunityObject) {
            $stageField = $opportunityObject->fields()->whereIn('slug', ['stage', 'status', 'etape'])->first();
            if ($stageField) {
                $rows = CrmRecordValue::query()
                    ->join('crm_records', 'crm_records.id', '=', 'crm_record_values.crm_record_id')
                    ->where('crm_records.team_id', $currentTeam->id)
                    ->where('crm_records.crm_object_id', $opportunityObject->id)
                    ->where('crm_record_values.crm_field_id', $stageField->id)
                    ->selectRaw("COALESCE(NULLIF(crm_record_values.value_text, ''), NULLIF(crm_record_values.value_json::text, ''), NULLIF(crm_record_values.value_json::text, 'null'), 'Sans étape') as stage, COUNT(*) as total")
                    ->groupBy('stage')
                    ->orderByDesc('total')
                    ->get();
                $total = max(1, (int) $rows->sum('total'));
                $pipeline = [
                    'object' => ['name' => $opportunityObject->name, 'slug' => $opportunityObject->slug],
                    'stages' => $rows->map(fn ($r) => [
                        'name' => trim((string) $r->stage, '"') ?: 'Sans étape',
                        'count' => (int) $r->total,
                        'percent' => round(((int) $r->total / $total) * 100),
                    ])->values(),
                ];
            }
        }

        $recentActivities = CrmActivity::query()
            ->where('team_id', $currentTeam->id)
            ->with('record:id,display_name,crm_object_id')
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'title' => $a->title,
                'type' => $a->type,
                'meta' => $a->meta,
                'record_id' => $a->crm_record_id,
                'record_name' => $a->record?->display_name,
                'created_at' => $a->created_at?->toIso8601String(),
            ])->values();

        $topCustomers = collect();
        if ($contactObject) {
            $topCustomers = CrmRecord::query()
                ->where('team_id', $currentTeam->id)
                ->where('crm_object_id', $contactObject->id)
                ->latest('updated_at')
                ->limit(5)
                ->get(['id', 'display_name', 'primary_phone', 'updated_at'])
                ->map(function ($r) use ($currentTeam) {
                    $calls = CallOutcome::query()
                        ->where('team_id', $currentTeam->id)
                        ->when($r->primary_phone, fn ($q) => $q->where('caller', $r->primary_phone))
                        ->count();

                    return [
                        'id' => $r->id,
                        'name' => $r->display_name ?: ('#'.$r->id),
                        'phone' => $r->primary_phone,
                        'calls_count' => $r->primary_phone ? $calls : 0,
                        'last_interaction' => $r->updated_at?->toIso8601String(),
                    ];
                })->values();
        }

        $recentRecords = CrmRecord::query()
            ->where('team_id', $currentTeam->id)
            ->with('object:id,name')
            ->latest('id')
            ->limit(8)
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'display_name' => $r->display_name,
                'object' => $r->object?->name,
                'created_at' => $r->created_at?->toIso8601String(),
            ])->values();

        $canConfigure = CrmAccess::can($request->user(), $currentTeam, 'configure');

        return Inertia::render('crm/Dashboard', [
            'filters' => [
                'range' => $range,
                'from' => $start->toDateString(),
                'to' => $end->toDateString(),
            ],
            'kpis' => [
                'total_calls' => ['value' => $callsInPeriod, 'previous' => $callsPrev],
                'new_contacts' => ['value' => $newContacts, 'previous' => $newContactsPrev],
                'active_opportunities' => ['value' => $activeOpportunities, 'previous' => $activeOpportunitiesPrev, 'label' => $opportunityObject ? $opportunityObject->name : __('Enregistrements (période)')],
                'successful_outcomes' => ['value' => $successfulOutcomes, 'previous' => $successfulOutcomesPrev],
            ],
            'series' => $series,
            'pipeline' => $pipeline,
            'objects' => $objects->map(fn ($o) => [
                'id' => $o->id,
                'name' => $o->name,
                'slug' => $o->slug,
                'records_count' => $o->records_count,
            ])->values(),
            'recentRecords' => $recentRecords,
            'recentActivities' => $recentActivities,
            'topCustomers' => $topCustomers,
            'contactObjectSlug' => $contactObject?->slug,
            'totalRecords' => CrmRecord::query()->where('team_id', $currentTeam->id)->count(),
            'canConfigure' => $canConfigure,
        ]);
    }

    public function automations(Request $request, Team $currentTeam): Response
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'configure'), 403);

        $automations = CrmAutomation::query()
            ->where('team_id', $currentTeam->id)
            ->with('object:id,name')
            ->latest('id')
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'name' => $a->name,
                'trigger' => $a->trigger,
                'action' => $a->action,
                'is_active' => $a->is_active,
                'object' => $a->object?->name,
                'config' => $a->config,
            ]);

        $runs = CrmAutomationRun::query()
            ->where('team_id', $currentTeam->id)
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn ($r) => ['id' => $r->id, 'automation_id' => $r->crm_automation_id, 'trigger' => $r->trigger, 'status' => $r->status, 'created_at' => $r->created_at?->toIso8601String()]);

        return Inertia::render('settings/crm/Automations', [
            'automations' => $automations,
            'runs' => $runs,
            'objects' => $currentTeam->crmObjects()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function storeAutomation(Request $request, Team $currentTeam): RedirectResponse
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'configure'), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'trigger' => ['required', 'string', 'in:record_created,call_outcome'],
            'action' => ['required', 'string', 'in:create_activity'],
            'crm_object_id' => ['nullable', 'integer'],
            'title' => ['nullable', 'string', 'max:120'],
            'outcome_equals' => ['nullable', 'string', 'max:60'],
        ]);

        $objectId = $data['crm_object_id'] ?? null;
        if ($objectId) {
            abort_unless($currentTeam->crmObjects()->where('id', $objectId)->exists(), 422);
        }

        CrmAutomation::query()->create([
            'team_id' => $currentTeam->id,
            'crm_object_id' => $objectId ?: null,
            'name' => $data['name'],
            'trigger' => $data['trigger'],
            'action' => $data['action'],
            'is_active' => true,
            'config' => ['title' => $data['title'] ?? $data['name'], 'outcome_equals' => $data['outcome_equals'] ?? null],
        ]);

        return back();
    }

    public function destroyAutomation(Request $request, Team $currentTeam, CrmAutomation $automation): RedirectResponse
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'configure'), 403);
        abort_unless($automation->team_id === $currentTeam->id, 404);
        $automation->delete();

        return back();
    }

    public function permissions(Request $request, Team $currentTeam): Response
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'configure'), 403);

        return Inertia::render('settings/crm/Permissions', [
            'permissions' => $currentTeam->crm_permissions ?? [],
            'roles' => ['owner', 'admin', 'supervisor', 'member'],
        ]);
    }

    public function updatePermissions(Request $request, Team $currentTeam): RedirectResponse
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'configure'), 403);
        $data = $request->validate(['permissions' => ['required', 'array']]);
        $currentTeam->forceFill(['crm_permissions' => $data['permissions']])->save();

        return back();
    }

    public function toggleModule(Request $request, Team $currentTeam): RedirectResponse
    {
        abort_unless(in_array($request->user()->teamRole($currentTeam)?->value, ['owner', 'admin'], true), 403);

        $currentTeam->forceFill([
            'crm_enabled' => ! (bool) ($currentTeam->crm_enabled ?? true),
        ])->save();

        return back();
    }

    public function toggleObject(Request $request, Team $currentTeam, CrmObject $object): RedirectResponse
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'configure'), 403);
        abort_unless($object->team_id === $currentTeam->id, 404);

        $object->forceFill(['is_active' => ! $object->is_active])->save();

        return back();
    }

    public function audit(Request $request, Team $currentTeam): Response
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'configure'), 403);

        $logs = CrmAuditLog::query()
            ->where('team_id', $currentTeam->id)
            ->with('user:id,name')
            ->latest('id')
            ->paginate(25)
            ->through(fn ($log) => [
                'id' => $log->id,
                'action' => $log->action,
                'entity_type' => $log->entity_type,
                'entity_id' => $log->entity_id,
                'meta' => $log->meta,
                'user' => $log->user?->name,
                'created_at' => $log->created_at?->toIso8601String(),
            ]);

        return Inertia::render('settings/crm/Audit', ['logs' => $logs]);
    }

    public function index(Request $request, Team $currentTeam): RedirectResponse
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'configure'), 403);

        return redirect()->route('crm-settings.edit');
    }

    public function installTemplate(Request $request, Team $currentTeam, CrmSchemaService $schema): RedirectResponse
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'configure'), 403);
        $data = $request->validate(['template' => ['required', 'string', 'in:support,sales']]);

        $templates = [
            'support' => [
                'name' => 'Tickets support', 'slug' => 'support_tickets', 'singular_name' => 'Ticket', 'plural_name' => 'Tickets',
                'fields' => [
                    ['name' => 'Sujet', 'slug' => 'subject', 'type' => CrmField::TYPE_TEXT, 'is_required' => true, 'show_in_list' => true],
                    ['name' => 'Statut', 'slug' => 'status', 'type' => CrmField::TYPE_SELECT, 'show_in_list' => true, 'options' => ['Ouvert', 'En cours', 'Résolu']],
                    ['name' => 'Priorité', 'slug' => 'priority', 'type' => CrmField::TYPE_SELECT, 'show_in_list' => true, 'options' => ['Basse', 'Moyenne', 'Haute']],
                    ['name' => 'Description', 'slug' => 'description', 'type' => CrmField::TYPE_TEXTAREA, 'show_in_list' => false],
                ],
            ],
            'sales' => [
                'name' => 'Opportunités', 'slug' => 'opportunities', 'singular_name' => 'Opportunité', 'plural_name' => 'Opportunités',
                'fields' => [
                    ['name' => 'Titre', 'slug' => 'title', 'type' => CrmField::TYPE_TEXT, 'is_required' => true, 'show_in_list' => true],
                    ['name' => 'Montant', 'slug' => 'amount', 'type' => CrmField::TYPE_DECIMAL, 'show_in_list' => true],
                    ['name' => 'Étape', 'slug' => 'stage', 'type' => CrmField::TYPE_SELECT, 'show_in_list' => true, 'options' => ['Nouveau', 'Qualifié', 'Proposition', 'Gagné', 'Perdu']],
                    ['name' => 'Notes', 'slug' => 'notes', 'type' => CrmField::TYPE_TEXTAREA, 'show_in_list' => false],
                ],
            ],
        ];

        $template = $templates[$data['template']];
        $object = $currentTeam->crmObjects()->where('slug', $template['slug'])->first();
        if (! $object) {
            $object = CrmObject::query()->create([
                'team_id' => $currentTeam->id,
                'name' => $template['name'],
                'slug' => $template['slug'],
                'singular_name' => $template['singular_name'],
                'plural_name' => $template['plural_name'],
                'is_system' => false,
                'is_active' => true,
            ]);

            foreach ($template['fields'] as $index => $field) {
                $created = CrmField::query()->create([
                    'team_id' => $currentTeam->id,
                    'crm_object_id' => $object->id,
                    'name' => $field['name'],
                    'slug' => $field['slug'],
                    'type' => $field['type'],
                    'label' => $field['name'],
                    'is_required' => (bool) ($field['is_required'] ?? false),
                    'show_in_list' => (bool) ($field['show_in_list'] ?? false),
                    'sort_order' => $index,
                ]);
                foreach (($field['options'] ?? []) as $i => $option) {
                    $created->options()->create([
                        'label' => $option,
                        'value' => Str::slug($option, '_') ?: 'option_'.($i + 1),
                        'sort_order' => $i,
                    ]);
                }
            }
        }

        return back();
    }

    public function store(Request $request, Team $currentTeam, CrmSchemaService $schema): RedirectResponse
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'configure'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'singular_name' => ['nullable', 'string', 'max:80'],
            'plural_name' => ['nullable', 'string', 'max:80'],
            'icon' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $slug = $schema->slugify($data['name']);
        $base = $slug;
        $i = 2;
        while ($currentTeam->crmObjects()->where('slug', $slug)->exists()) {
            $slug = $base.'_'.$i++;
        }

        $object = CrmObject::query()->create([
            'team_id' => $currentTeam->id,
            'name' => $data['name'],
            'slug' => $slug,
            'singular_name' => ($data['singular_name'] ?? null) ?: $data['name'],
            'plural_name' => ($data['plural_name'] ?? null) ?: $data['name'],
            'icon' => $data['icon'] ?? null,
            'description' => $data['description'] ?? null,
            'is_system' => false,
            'is_active' => true,
        ]);

        CrmField::query()->create([
            'team_id' => $currentTeam->id,
            'crm_object_id' => $object->id,
            'name' => 'Nom',
            'slug' => 'name',
            'type' => CrmField::TYPE_TEXT,
            'label' => 'Nom',
            'is_required' => true,
            'is_searchable' => true,
            'show_in_list' => true,
            'sort_order' => 0,
        ]);
        CrmAudit::log($currentTeam->id, $request->user()->id, 'object.created', 'crm_object', $object->id, ['slug' => $object->slug]);

        return back();
    }

    public function create(Request $request, Team $currentTeam, CrmSchemaService $schema): Response
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'configure'), 403);
        $schema->ensureDefaultObject($currentTeam);

        return Inertia::render('settings/crm/ObjectCreate', [
            'fieldTypes' => CrmField::TYPES,
            'objects' => $currentTeam->crmObjects()->orderBy('name')->get(['id', 'name', 'slug'])->map(fn ($o) => ['id' => $o->id, 'name' => $o->name, 'slug' => $o->slug])->values(),
            'iconOptions' => [
                'User', 'Users', 'Building2', 'Contact', 'Headset', 'Phone', 'Mail', 'Calendar', 'FileText',
                'Briefcase', 'ShoppingCart', 'Tag', 'Ticket', 'CircleDollarSign', 'Folder', 'Star', 'Heart', 'Package', 'Database',
            ],
        ]);
    }

    public function storeFull(Request $request, Team $currentTeam, CrmSchemaService $schema): RedirectResponse
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'configure'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'singular_name' => ['nullable', 'string', 'max:80'],
            'plural_name' => ['nullable', 'string', 'max:80'],
            'icon' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:255'],
            'fields' => ['required', 'array', 'min:1'],
            'fields.*.label' => ['required', 'string', 'max:80'],
            'fields.*.name' => ['nullable', 'string', 'max:80'],
            'fields.*.type' => ['required', 'string', 'in:'.implode(',', CrmField::TYPES)],
            'fields.*.description' => ['nullable', 'string', 'max:255'],
            'fields.*.placeholder' => ['nullable', 'string', 'max:120'],
            'fields.*.is_required' => ['sometimes', 'boolean'],
            'fields.*.is_unique' => ['sometimes', 'boolean'],
            'fields.*.default_value' => ['nullable'],
            'fields.*.options' => ['nullable', 'array'],
            'fields.*.options.*' => ['nullable', 'string', 'max:120'],
            'fields.*.config' => ['nullable', 'array'],
            'relations' => ['nullable', 'array'],
            'relations.*.name' => ['required', 'string', 'max:80'],
            'relations.*.to_object_id' => ['required', 'integer'],
        ]);

        $slug = $schema->slugify($data['name']);
        $base = $slug;
        $i = 2;
        while ($currentTeam->crmObjects()->where('slug', $slug)->exists()) {
            $slug = $base.'_'.$i++;
        }

        $seen = [];
        $fieldPayloads = [];
        foreach (array_values($data['fields']) as $index => $field) {
            $label = trim((string) $field['label']);
            $fieldSlug = $schema->slugify($field['name'] ?? $label);
            if ($fieldSlug === '') {
                $fieldSlug = 'field_'.($index + 1);
            }
            if (in_array($fieldSlug, $seen, true)) {
                throw ValidationException::withMessages([
                    "fields.$index.name" => __('Internal name must be unique.'),
                ]);
            }
            $seen[] = $fieldSlug;

            $options = collect($field['options'] ?? [])->map(fn ($v) => trim((string) $v))->filter()->values()->all();
            if (in_array($field['type'], [CrmField::TYPE_SELECT, CrmField::TYPE_MULTISELECT], true) && $options === []) {
                throw ValidationException::withMessages([
                    "fields.$index.options" => __('At least one option is required.'),
                ]);
            }

            $fieldPayloads[] = [
                'name' => $label,
                'slug' => $fieldSlug,
                'type' => $field['type'],
                'label' => $label,
                'is_required' => (bool) ($field['is_required'] ?? false),
                'is_unique' => (bool) ($field['is_unique'] ?? false),
                'is_searchable' => in_array($field['type'], [CrmField::TYPE_TEXT, CrmField::TYPE_PHONE, CrmField::TYPE_EMAIL], true),
                'show_in_list' => $index < 4,
                'placeholder' => $field['placeholder'] ?? null,
                'default_value' => $field['default_value'] ?? null,
                'sort_order' => $index,
                'config' => array_filter([
                    'description' => $field['description'] ?? null,
                    'placeholder' => $field['placeholder'] ?? null,
                    ...((array) ($field['config'] ?? [])),
                ], fn ($v) => $v !== null && $v !== ''),
                'options' => $options,
            ];
        }

        $object = DB::transaction(function () use ($currentTeam, $request, $data, $slug, $fieldPayloads) {
            $object = CrmObject::query()->create([
                'team_id' => $currentTeam->id,
                'name' => $data['name'],
                'slug' => $slug,
                'singular_name' => ($data['singular_name'] ?? null) ?: $data['name'],
                'plural_name' => ($data['plural_name'] ?? null) ?: $data['name'],
                'icon' => $data['icon'] ?? null,
                'description' => $data['description'] ?? null,
                'is_system' => false,
                'is_active' => true,
            ]);

            foreach ($fieldPayloads as $payload) {
                $options = $payload['options'];
                unset($payload['options']);
                $field = CrmField::query()->create([
                    'team_id' => $currentTeam->id,
                    'crm_object_id' => $object->id,
                    ...$payload,
                ]);

                foreach ($options as $i => $option) {
                    $field->options()->create([
                        'label' => $option,
                        'value' => Str::slug($option, '_') ?: 'option_'.($i + 1),
                        'sort_order' => $i,
                    ]);
                }
            }

            foreach (($data['relations'] ?? []) as $rel) {
                $toId = (int) $rel['to_object_id'];
                if (! $currentTeam->crmObjects()->whereKey($toId)->exists()) {
                    continue;
                }
                CrmRelationship::query()->create([
                    'team_id' => $currentTeam->id,
                    'from_object_id' => $object->id,
                    'to_object_id' => $toId,
                    'name' => $rel['name'],
                    'from_label' => $rel['name'],
                    'to_label' => $rel['name'],
                ]);
            }

            CrmAudit::log($currentTeam->id, $request->user()->id, 'object.created', 'crm_object', $object->id, ['slug' => $object->slug, 'fields' => count($fieldPayloads)]);

            return $object;
        });

        return redirect()->route('crm.objects.show', ['current_team' => $currentTeam->slug, 'objectSlug' => $object->slug]);
    }

    public function edit(Request $request, Team $currentTeam, CrmObject $object, CrmSchemaService $schema): Response
    {
        abort_unless($object->team_id === $currentTeam->id, 404);
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'configure'), 403);
        $schema->ensureDefaultObject($currentTeam);

        $object->load(['fields' => fn ($q) => $q->orderBy('sort_order'), 'fields.options']);

        $relations = CrmRelationship::query()
            ->where('team_id', $currentTeam->id)
            ->where('from_object_id', $object->id)
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'to_object_id' => $r->to_object_id,
            ])->values();

        return Inertia::render('settings/crm/ObjectEdit', [
            'object' => [
                'id' => $object->id,
                'name' => $object->name,
                'singular_name' => $object->singular_name,
                'plural_name' => $object->plural_name,
                'icon' => $object->icon,
                'description' => $object->description,
                'slug' => $object->slug,
            ],
            'fields' => $object->fields->map(fn (CrmField $field) => [
                'id' => $field->id,
                'label' => $field->label ?: $field->name,
                'name' => $field->slug,
                'type' => $field->type,
                'description' => data_get($field->config, 'description'),
                'placeholder' => data_get($field->config, 'placeholder', $field->placeholder),
                'is_required' => (bool) $field->is_required,
                'is_unique' => (bool) $field->is_unique,
                'default_value' => $field->default_value,
                'options' => $field->options->pluck('label')->values(),
                'config' => $field->config ?? [],
            ])->values(),
            'relations' => $relations,
            'fieldTypes' => CrmField::TYPES,
            'objects' => $currentTeam->crmObjects()->where('id', '!=', $object->id)->orderBy('name')->get(['id', 'name', 'slug'])->map(fn ($o) => ['id' => $o->id, 'name' => $o->name, 'slug' => $o->slug])->values(),
            'iconOptions' => [
                'User', 'Users', 'Building2', 'Contact', 'Headset', 'Phone', 'Mail', 'Calendar', 'FileText',
                'Briefcase', 'ShoppingCart', 'Tag', 'Ticket', 'CircleDollarSign', 'Folder', 'Star', 'Heart', 'Package', 'Database',
            ],
        ]);
    }

    public function updateFull(Request $request, Team $currentTeam, CrmObject $object, CrmSchemaService $schema): RedirectResponse
    {
        abort_unless($object->team_id === $currentTeam->id, 404);
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'configure'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'singular_name' => ['nullable', 'string', 'max:80'],
            'plural_name' => ['nullable', 'string', 'max:80'],
            'icon' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:255'],
            'fields' => ['required', 'array', 'min:1'],
            'fields.*.id' => ['nullable', 'integer'],
            'fields.*.label' => ['required', 'string', 'max:80'],
            'fields.*.name' => ['nullable', 'string', 'max:80'],
            'fields.*.type' => ['required', 'string', 'in:'.implode(',', CrmField::TYPES)],
            'fields.*.description' => ['nullable', 'string', 'max:255'],
            'fields.*.placeholder' => ['nullable', 'string', 'max:120'],
            'fields.*.is_required' => ['sometimes', 'boolean'],
            'fields.*.is_unique' => ['sometimes', 'boolean'],
            'fields.*.default_value' => ['nullable'],
            'fields.*.options' => ['nullable', 'array'],
            'fields.*.options.*' => ['nullable', 'string', 'max:120'],
            'fields.*.config' => ['nullable', 'array'],
            'relations' => ['nullable', 'array'],
            'relations.*.id' => ['nullable', 'integer'],
            'relations.*.name' => ['required', 'string', 'max:80'],
            'relations.*.to_object_id' => ['required', 'integer'],
        ]);

        $seen = [];
        $fieldPayloads = [];
        foreach (array_values($data['fields']) as $index => $field) {
            $label = trim((string) $field['label']);
            $fieldSlug = $schema->slugify($field['name'] ?? $label);
            if ($fieldSlug === '') {
                $fieldSlug = 'field_'.($index + 1);
            }
            if (in_array($fieldSlug, $seen, true)) {
                throw ValidationException::withMessages([
                    "fields.$index.name" => __('Internal name must be unique.'),
                ]);
            }
            $seen[] = $fieldSlug;

            $options = collect($field['options'] ?? [])->map(fn ($v) => trim((string) $v))->filter()->values()->all();
            if (in_array($field['type'], [CrmField::TYPE_SELECT, CrmField::TYPE_MULTISELECT], true) && $options === []) {
                throw ValidationException::withMessages([
                    "fields.$index.options" => __('At least one option is required.'),
                ]);
            }

            $fieldPayloads[] = [
                'id' => isset($field['id']) ? (int) $field['id'] : null,
                'name' => $label,
                'slug' => $fieldSlug,
                'type' => $field['type'],
                'label' => $label,
                'is_required' => (bool) ($field['is_required'] ?? false),
                'is_unique' => (bool) ($field['is_unique'] ?? false),
                'placeholder' => $field['placeholder'] ?? null,
                'default_value' => $field['default_value'] ?? null,
                'sort_order' => $index,
                'config' => array_filter([
                    'description' => $field['description'] ?? null,
                    'placeholder' => $field['placeholder'] ?? null,
                    ...((array) ($field['config'] ?? [])),
                ], fn ($v) => $v !== null && $v !== ''),
                'options' => $options,
            ];
        }

        DB::transaction(function () use ($currentTeam, $request, $object, $data, $fieldPayloads) {
            $object->update([
                'name' => $data['name'],
                'singular_name' => ($data['singular_name'] ?? null) ?: $data['name'],
                'plural_name' => ($data['plural_name'] ?? null) ?: $data['name'],
                'icon' => $data['icon'] ?? null,
                'description' => $data['description'] ?? null,
            ]);

            $keptIds = [];
            foreach ($fieldPayloads as $payload) {
                $options = $payload['options'];
                $fieldId = $payload['id'];
                unset($payload['options'], $payload['id']);

                $existing = $fieldId
                    ? CrmField::query()->where('crm_object_id', $object->id)->where('team_id', $currentTeam->id)->whereKey($fieldId)->first()
                    : null;

                if ($existing) {
                    $existing->update($payload);
                    $field = $existing;
                } else {
                    $field = CrmField::query()->create([
                        'team_id' => $currentTeam->id,
                        'crm_object_id' => $object->id,
                        ...$payload,
                        'is_searchable' => in_array($payload['type'], [CrmField::TYPE_TEXT, CrmField::TYPE_PHONE, CrmField::TYPE_EMAIL], true),
                        'show_in_list' => $payload['sort_order'] < 4,
                        'is_active' => true,
                    ]);
                }

                $keptIds[] = $field->id;
                $field->options()->delete();
                foreach ($options as $i => $option) {
                    $field->options()->create([
                        'label' => $option,
                        'value' => Str::slug($option, '_') ?: 'option_'.($i + 1),
                        'sort_order' => $i,
                    ]);
                }
            }

            $removed = CrmField::query()->where('crm_object_id', $object->id)->where('team_id', $currentTeam->id)->whereNotIn('id', $keptIds)->get();
            foreach ($removed as $field) {
                $hasValues = CrmRecordValue::query()->where('crm_field_id', $field->id)->exists();
                if ($hasValues) {
                    $field->update(['is_active' => false, 'sort_order' => 999]);
                } else {
                    $field->options()->delete();
                    $field->delete();
                }
            }

            $keptRelIds = [];
            foreach (($data['relations'] ?? []) as $rel) {
                $toId = (int) $rel['to_object_id'];
                if ($toId === $object->id || ! $currentTeam->crmObjects()->whereKey($toId)->exists()) {
                    continue;
                }
                $payload = [
                    'team_id' => $currentTeam->id,
                    'from_object_id' => $object->id,
                    'to_object_id' => $toId,
                    'name' => $rel['name'],
                    'from_label' => $rel['name'],
                    'to_label' => $rel['name'],
                ];
                $relId = isset($rel['id']) ? (int) $rel['id'] : null;
                $existing = $relId ? CrmRelationship::query()->where('team_id', $currentTeam->id)->where('from_object_id', $object->id)->whereKey($relId)->first() : null;
                if ($existing) {
                    $existing->update($payload);
                    $keptRelIds[] = $existing->id;
                } else {
                    $keptRelIds[] = CrmRelationship::query()->create($payload)->id;
                }
            }
            $toDelete = CrmRelationship::query()->where('team_id', $currentTeam->id)->where('from_object_id', $object->id)->whereNotIn('id', $keptRelIds)->pluck('id');
            if ($toDelete->isNotEmpty()) {
                CrmRecordRelation::query()->whereIn('crm_relationship_id', $toDelete)->delete();
                CrmRelationship::query()->whereIn('id', $toDelete)->delete();
            }

            CrmAudit::log($currentTeam->id, $request->user()->id, 'object.updated', 'crm_object', $object->id, ['slug' => $object->slug, 'fields' => count($fieldPayloads)]);
        });

        return redirect()->route('crm.objects.show', ['current_team' => $currentTeam->slug, 'objectSlug' => $object->slug]);
    }

    public function update(Request $request, Team $currentTeam, CrmObject $object): RedirectResponse
    {
        abort_unless($object->team_id === $currentTeam->id, 404);
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'configure'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'singular_name' => ['nullable', 'string', 'max:80'],
            'plural_name' => ['nullable', 'string', 'max:80'],
            'icon' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $object->update([
            'name' => $data['name'],
            'singular_name' => ($data['singular_name'] ?? null) ?: $data['name'],
            'plural_name' => ($data['plural_name'] ?? null) ?: $data['name'],
            'icon' => $data['icon'] ?? null,
            'description' => $data['description'] ?? null,
        ]);

        CrmAudit::log($currentTeam->id, $request->user()->id, 'object.updated', 'crm_object', $object->id, ['slug' => $object->slug]);

        return back();
    }

    public function destroy(Request $request, Team $currentTeam, CrmObject $object): RedirectResponse
    {
        abort_unless($object->team_id === $currentTeam->id, 404);
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'configure'), 403);

        if ($object->records()->exists()) {
            throw ValidationException::withMessages(['object' => __('Impossible de supprimer un objet contenant des enregistrements.')]);
        }

        CrmAudit::log($currentTeam->id, $request->user()->id, 'object.deleted', 'crm_object', $object->id, ['slug' => $object->slug]);
        $object->delete();

        return back();
    }
}
