<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\CallOutcome;
use App\Models\CrmActivity;
use App\Models\CrmField;
use App\Models\CrmObject;
use App\Models\CrmRecord;
use App\Models\CrmRecordRelation;
use App\Models\CrmRecordValue;
use App\Models\CrmRelationship;
use App\Models\CrmView;
use App\Models\Team;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\CrmAudit;
use App\Services\Crm\CrmRecordService;
use App\Services\Crm\CrmSchemaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CrmRecordsController extends Controller
{
    public function findOrCreate(Request $request, Team $currentTeam, CrmSchemaService $schema, CrmRecordService $records): JsonResponse
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'records'), 403);
        $object = $schema->ensureDefaultObject($currentTeam);

        $data = $request->validate([
            'phone' => ['required', 'string', 'max:40'],
            'name' => ['nullable', 'string', 'max:120'],
        ]);

        $phone = $records->normalizePhone($data['phone']);
        if (! $phone) {
            return response()->json(['record' => null], 422);
        }

        $record = CrmRecord::query()->where('team_id', $currentTeam->id)->where('primary_phone', $phone)->first();
        if (! $record) {
            $values = ['phone' => $phone];
            $name = trim((string) ($data['name'] ?? ''));
            $values['name'] = $name !== '' ? $name : $phone;
            $record = $records->create($object, $values, $request->user()->id);
        }

        return response()->json([
            'record' => [
                'id' => $record->id,
                'display_name' => $record->display_name,
                'primary_phone' => $record->primary_phone,
                'url' => route('crm.records.show', ['current_team' => $currentTeam->slug, 'record' => $record->id]),
            ],
        ]);
    }

    public function lookup(Request $request, Team $currentTeam, CrmSchemaService $schema, CrmRecordService $records): JsonResponse
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'view'), 403);
        $schema->ensureDefaultObject($currentTeam);

        $phone = $records->normalizePhone((string) $request->query('phone', ''));
        if (! $phone) {
            return response()->json(['record' => null]);
        }

        $record = CrmRecord::query()
            ->where('team_id', $currentTeam->id)
            ->where('primary_phone', $phone)
            ->with(['object:id,name,singular_name', 'values.field:id,name,label,field_type'])
            ->latest('id')
            ->first();

        return response()->json([
            'record' => $record ? [
                'id' => $record->id,
                'display_name' => $record->display_name,
                'primary_phone' => $record->primary_phone,
                'primary_email' => $record->primary_email,
                'object_name' => $record->object?->singular_name ?: $record->object?->name,
                'url' => route('crm.records.show', ['current_team' => $currentTeam->slug, 'record' => $record->id]),
                'fields' => $record->values
                    ->filter(fn ($v) => $v->field && $v->value !== null && $v->value !== '')
                    ->take(8)
                    ->map(fn ($v) => [
                        'label' => $v->field->label ?: $v->field->name,
                        'value' => $v->value,
                    ])->values()->all(),
            ] : null,
        ]);
    }

    public function storeView(Request $request, Team $currentTeam): RedirectResponse
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'view'), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'object_id' => ['required', 'integer'],
            'is_shared' => ['boolean'],
            'config' => ['nullable', 'array'],
        ]);

        $object = $currentTeam->crmObjects()->findOrFail($data['object_id']);

        CrmView::query()->create([
            'team_id' => $currentTeam->id,
            'crm_object_id' => $object->id,
            'user_id' => $request->user()->id,
            'is_shared' => (bool) ($data['is_shared'] ?? false),
            'name' => $data['name'],
            'config' => $data['config'] ?? [],
        ]);

        return back();
    }

    public function destroyView(Request $request, Team $currentTeam, CrmView $view): RedirectResponse
    {
        abort_unless($view->team_id === $currentTeam->id && $view->user_id === $request->user()->id, 404);
        $view->delete();

        return back();
    }

    public function import(Request $request, Team $currentTeam, CrmSchemaService $schema, CrmRecordService $service): RedirectResponse
    {
        $object = $this->resolveObject($request, $currentTeam, $schema);
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'records', $object), 403);

        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ]);

        $handle = fopen($request->file('file')->getRealPath(), 'r');
        if (! $handle) {
            return back();
        }

        $header = fgetcsv($handle);
        if (! $header) {
            fclose($handle);

            return back();
        }
        $header = array_map(fn ($h) => Str::slug((string) $h, '_'), $header);
        $fields = $object->fields()->where('is_active', true)->get();
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];

        while (($row = fgetcsv($handle)) !== false) {
            if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $assoc = [];
            foreach ($header as $i => $key) {
                $assoc[$key] = $row[$i] ?? null;
            }
            $values = [];
            foreach ($fields as $field) {
                if (array_key_exists($field->slug, $assoc)) {
                    $values[$field->slug] = $assoc[$field->slug];
                } elseif (array_key_exists(Str::slug($field->name, '_'), $assoc)) {
                    $values[$field->slug] = $assoc[Str::slug($field->name, '_')];
                }
            }
            if ($values === []) {
                $skipped++;

                continue;
            }
            try {
                $phone = $service->normalizePhone((string) ($values['phone'] ?? $assoc['telephone'] ?? $assoc['primary_phone'] ?? ''));
                $existing = $phone
                    ? CrmRecord::query()->where('team_id', $currentTeam->id)->where('crm_object_id', $object->id)->where('primary_phone', $phone)->first()
                    : null;
                if ($existing) {
                    $service->update($existing, $values);
                    $updated++;
                } else {
                    $service->create($object, $values, $request->user()->id);
                    $created++;
                }
            } catch (\Throwable $e) {
                $errors[] = $e->getMessage();
            }
            if (($created + $updated + $skipped + count($errors)) >= 2000) {
                break;
            }
        }
        fclose($handle);

        return back()->with('import_report', [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'errors' => array_slice($errors, 0, 5),
        ]);
    }

    public function duplicates(Request $request, Team $currentTeam, CrmSchemaService $schema): Response
    {
        $object = $this->resolveObject($request, $currentTeam, $schema);
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'records', $object), 403);

        $duplicates = CrmRecord::query()
            ->selectRaw('primary_phone, COUNT(*) as count')
            ->where('team_id', $currentTeam->id)
            ->where('crm_object_id', $object->id)
            ->whereNotNull('primary_phone')
            ->where('primary_phone', '!=', '')
            ->groupBy('primary_phone')
            ->havingRaw('COUNT(*) > 1')
            ->limit(100)
            ->get();

        $groups = [];
        foreach ($duplicates as $dup) {
            $groups[] = [
                'phone' => $dup->primary_phone,
                'count' => (int) $dup->count,
                'records' => CrmRecord::query()
                    ->where('team_id', $currentTeam->id)
                    ->where('crm_object_id', $object->id)
                    ->where('primary_phone', $dup->primary_phone)
                    ->latest('id')
                    ->get(['id', 'display_name', 'primary_phone', 'primary_email', 'created_at'])
                    ->map(fn ($r) => ['id' => $r->id, 'display_name' => $r->display_name, 'primary_phone' => $r->primary_phone, 'primary_email' => $r->primary_email, 'created_at' => $r->created_at?->toIso8601String()]),
            ];
        }

        return Inertia::render('crm/Duplicates', [
            'object' => $this->objectPayload($object),
            'groups' => $groups,
        ]);
    }

    public function export(Request $request, Team $currentTeam, CrmSchemaService $schema): StreamedResponse
    {
        $object = $this->resolveObject($request, $currentTeam, $schema);
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'view', $object), 403);
        $fields = $object->fields()->where('is_active', true)->orderBy('sort_order')->get();
        $search = trim((string) $request->query('search', ''));

        $records = CrmRecord::query()
            ->where('team_id', $currentTeam->id)
            ->where('crm_object_id', $object->id)
            ->with('values')
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes(mb_strtolower($search), '%_\\').'%';
                $query->where(function ($q) use ($like) {
                    $q->whereRaw("LOWER(COALESCE(display_name, '')) LIKE ? ESCAPE '\\'", [$like])
                        ->orWhereRaw("LOWER(COALESCE(primary_phone, '')) LIKE ? ESCAPE '\\'", [$like])
                        ->orWhereRaw("LOWER(COALESCE(primary_email, '')) LIKE ? ESCAPE '\\'", [$like]);
                });
            })
            ->latest('id')
            ->limit(5000)
            ->get();

        $filename = $object->slug.'-export-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($records, $fields): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_merge(['id', 'display_name', 'primary_phone', 'primary_email'], $fields->pluck('name')->all()));
            foreach ($records as $record) {
                $values = $record->values->keyBy('crm_field_id');
                $row = [$record->id, $record->display_name, $record->primary_phone, $record->primary_email];
                foreach ($fields as $field) {
                    $row[] = $this->presentValue($field, $values->get($field->id));
                }
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function index(Request $request, Team $currentTeam, CrmSchemaService $schema): Response
    {
        $object = $this->resolveObject($request, $currentTeam, $schema);
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'view', $object), 403);

        $fields = $object->fields()->where('is_active', true)->orderBy('sort_order')->get();
        $listFields = $fields->where('show_in_list', true)->values();
        if ($listFields->isEmpty()) {
            $listFields = $fields
                ->reject(fn (CrmField $field) => in_array($field->type, [CrmField::TYPE_TEXTAREA, CrmField::TYPE_IMAGE, CrmField::TYPE_FILE], true))
                ->take(4)
                ->values();
        }

        // Avoid duplicating the primary name in a separate column (display_name already shown).
        $nameSlugs = ['name', 'nom', 'nom_complet', 'full_name'];
        $listFields = $listFields
            ->reject(fn (CrmField $field) => in_array($field->slug, $nameSlugs, true))
            ->values();
        $search = trim((string) $request->query('search', ''));
        $tab = (string) $request->query('tab', 'all');
        $sort = (string) $request->query('sort', 'created_at');
        $dir = strtolower((string) $request->query('dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $sortColumn = match ($sort) {
            'name' => 'display_name',
            'phone' => 'primary_phone',
            'email' => 'primary_email',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
            default => 'created_at',
        };

        $records = CrmRecord::query()
            ->where('team_id', $currentTeam->id)
            ->where('crm_object_id', $object->id)
            ->with(['values'])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes(mb_strtolower($search), '%_\\').'%';
                $query->where(function ($q) use ($like) {
                    $q->whereRaw("LOWER(COALESCE(display_name, '')) LIKE ? ESCAPE '\\'", [$like])
                        ->orWhereRaw("LOWER(COALESCE(primary_phone, '')) LIKE ? ESCAPE '\\'", [$like])
                        ->orWhereRaw("LOWER(COALESCE(primary_email, '')) LIKE ? ESCAPE '\\'", [$like]);
                });
            })
            ->when($tab === 'new', fn ($q) => $q->where('created_at', '>=', now()->startOfWeek()))
            ->when($tab === 'with_phone', fn ($q) => $q->whereNotNull('primary_phone')->where('primary_phone', '!=', ''))
            ->when($tab === 'without_phone', fn ($q) => $q->where(fn ($qq) => $qq->whereNull('primary_phone')->orWhere('primary_phone', '')))
            ->orderBy($sortColumn, $dir)
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString()
            ->through(function (CrmRecord $record) use ($listFields) {
                $values = $record->values->keyBy('crm_field_id');

                return [
                    'id' => $record->id,
                    'display_name' => $record->display_name,
                    'primary_phone' => $record->primary_phone,
                    'primary_email' => $record->primary_email,
                    'created_at' => $record->created_at?->toIso8601String(),
                    'updated_at' => $record->updated_at?->toIso8601String(),
                    'values' => $listFields->mapWithKeys(function (CrmField $field) use ($values) {
                        $value = $values->get($field->id);

                        return [$field->slug => $this->presentValue($field, $value)];
                    })->all(),
                ];
            });

        $base = CrmRecord::query()->where('team_id', $currentTeam->id)->where('crm_object_id', $object->id);
        $stats = [
            'total' => (clone $base)->count(),
            'with_phone' => (clone $base)->whereNotNull('primary_phone')->where('primary_phone', '!=', '')->count(),
            'without_phone' => (clone $base)->where(fn ($q) => $q->whereNull('primary_phone')->orWhere('primary_phone', ''))->count(),
            'this_week' => (clone $base)->where('created_at', '>=', now()->startOfWeek())->count(),
        ];

        return Inertia::render('crm/Index', [
            'objects' => $currentTeam->crmObjects()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug']),
            'object' => [
                'id' => $object->id,
                'name' => $object->name,
                'slug' => $object->slug,
                'singular_name' => $object->singular_name ?: $object->name,
            ],
            'fields' => $listFields->map(fn (CrmField $field) => [
                'id' => $field->id,
                'name' => $field->name,
                'slug' => $field->slug,
                'type' => $field->type,
            ])->values(),
            'records' => $records,
            'filters' => ['search' => $search, 'object' => $object->slug, 'tab' => $tab, 'sort' => $sort, 'dir' => $dir],
            'stats' => $stats,
            'importReport' => session('import_report'),
            'canManage' => CrmAccess::can($request->user(), $currentTeam, 'records'),
            'canConfigure' => CrmAccess::can($request->user(), $currentTeam, 'configure'),
        ]);
    }

    public function create(Request $request, Team $currentTeam, CrmSchemaService $schema): Response|JsonResponse
    {
        $object = $this->resolveObject($request, $currentTeam, $schema);
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'records', $object), 403);

        $prefill = [];
        $phone = trim((string) $request->query('phone', ''));
        if ($phone !== '') {
            $prefill['phone'] = $phone;
        }

        $linkTo = $request->integer('link_to') ?: null;
        $linkRelation = $request->integer('link_relation') ?: null;
        $linkContext = null;

        if ($linkTo && $linkRelation) {
            $relation = CrmRelationship::query()
                ->where('team_id', $currentTeam->id)
                ->where('id', $linkRelation)
                ->where('to_object_id', $object->id)
                ->with('fromObject:id,name,slug')
                ->first();

            $parent = CrmRecord::query()
                ->where('team_id', $currentTeam->id)
                ->where('id', $linkTo)
                ->first();

            if ($relation && $parent && $relation->from_object_id === $parent->crm_object_id) {
                $linkContext = [
                    'from_record_id' => $parent->id,
                    'from_record_name' => $parent->display_name ?: ('#'.$parent->id),
                    'from_object_name' => $relation->fromObject?->name,
                    'from_object_slug' => $relation->fromObject?->slug,
                    'relationship_id' => $relation->id,
                    'relationship_name' => $relation->name,
                ];
            }
        }

        $payload = [
            'object' => $this->objectPayload($object),
            'fields' => $this->fieldPayload($object),
            'record' => null,
            'prefill' => $prefill,
            'linkContext' => $linkContext,
        ];

        if ($request->wantsJson()) {
            return response()->json($payload);
        }

        return Inertia::render('crm/RecordForm', $payload);
    }

    public function store(Request $request, Team $currentTeam, CrmSchemaService $schema, CrmRecordService $service): RedirectResponse
    {
        $object = $this->resolveObject($request, $currentTeam, $schema);
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'records', $object), 403);

        $record = $service->create($object, $request->input('values', []), $request->user()->id);

        $linkTo = $request->integer('link_to') ?: null;
        $linkRelation = $request->integer('link_relation') ?: null;

        if ($linkTo && $linkRelation) {
            $relation = CrmRelationship::query()
                ->where('team_id', $currentTeam->id)
                ->where('id', $linkRelation)
                ->where('to_object_id', $object->id)
                ->first();

            $parent = CrmRecord::query()
                ->where('team_id', $currentTeam->id)
                ->where('id', $linkTo)
                ->first();

            if ($relation && $parent && $relation->from_object_id === $parent->crm_object_id) {
                CrmRecordRelation::query()->firstOrCreate([
                    'team_id' => $currentTeam->id,
                    'crm_relationship_id' => $relation->id,
                    'from_record_id' => $parent->id,
                    'to_record_id' => $record->id,
                ]);

                return to_route('crm.records.show', ['current_team' => $currentTeam->slug, 'record' => $parent->id]);
            }
        }

        return to_route('crm.objects.show', ['current_team' => $currentTeam->slug, 'objectSlug' => $object->slug]);
    }

    public function show(Request $request, Team $currentTeam, CrmRecord $record): Response
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'view'), 403);
        abort_unless($record->team_id === $currentTeam->id, 404);

        $object = $record->object()->firstOrFail();
        $record->load('values');
        $fields = $object->fields()->where('is_active', true)->orderBy('sort_order')->get();
        $values = $record->values->keyBy('crm_field_id');

        $phone = $record->primary_phone;
        $callOutcomes = CallOutcome::query()
            ->where('team_id', $currentTeam->id)
            ->when($phone, fn ($q) => $q->where('caller', $phone), fn ($q) => $q->whereRaw('1 = 0'))
            ->latest('started_at')
            ->limit(10)
            ->get(['id', 'direction', 'caller', 'outcome', 'notes', 'duration', 'started_at'])
            ->map(fn ($o) => [
                'id' => $o->id,
                'direction' => $o->direction,
                'phone' => $o->caller,
                'outcome' => $o->outcome,
                'notes' => $o->notes,
                'duration_seconds' => $o->duration,
                'started_at' => $o->started_at?->toIso8601String(),
            ])->values();

        $relationships = CrmRelationship::query()
            ->where('team_id', $currentTeam->id)
            ->where('from_object_id', $object->id)
            ->with('toObject:id,name,slug,singular_name')
            ->get();

        $related = [];
        foreach ($relationships as $rel) {
            $links = CrmRecordRelation::query()
                ->where('team_id', $currentTeam->id)
                ->where('crm_relationship_id', $rel->id)
                ->where('from_record_id', $record->id)
                ->with('toRecord:id,display_name,primary_phone,primary_email,created_at,crm_object_id')
                ->latest('id')
                ->limit(20)
                ->get();

            $targetFields = CrmField::query()
                ->where('crm_object_id', $rel->to_object_id)
                ->where('is_active', true)
                ->with('options:id,crm_field_id,label,value,sort_order')
                ->orderBy('sort_order')
                ->get(['id', 'name', 'slug', 'type', 'is_required', 'config']);

            $related[] = [
                'id' => $rel->id,
                'name' => $rel->name,
                'to_object' => $rel->toObject?->name,
                'to_object_singular' => $rel->toObject?->singular_name ?? $rel->toObject?->name,
                'to_object_slug' => $rel->toObject?->slug,
                'to_object_id' => $rel->to_object_id,
                'to_object_fields' => $targetFields->map(fn (CrmField $field) => [
                    'id' => $field->id,
                    'name' => $field->name,
                    'slug' => $field->slug,
                    'type' => $field->type,
                    'is_required' => (bool) $field->is_required,
                    'options' => $field->options->map(fn ($o) => ['label' => $o->label, 'value' => $o->value])->values(),
                ])->values(),
                'records' => $links->map(fn ($link) => [
                    'relation_id' => $link->id,
                    'id' => $link->toRecord?->id,
                    'display_name' => $link->toRecord?->display_name,
                    'primary_phone' => $link->toRecord?->primary_phone,
                    'primary_email' => $link->toRecord?->primary_email,
                    'created_at' => $link->toRecord?->created_at?->toIso8601String(),
                ])->values(),
                'options' => CrmRecord::query()
                    ->where('team_id', $currentTeam->id)
                    ->where('crm_object_id', $rel->to_object_id)
                    ->where('id', '!=', $record->id)
                    ->latest('id')
                    ->limit(50)
                    ->get(['id', 'display_name'])
                    ->map(fn ($r) => ['id' => $r->id, 'display_name' => $r->display_name ?: ('#'.$r->id)])
                    ->values(),
            ];
        }

        $activities = CrmActivity::query()
            ->where('team_id', $currentTeam->id)
            ->where('crm_record_id', $record->id)
            ->with('user:id,name')
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'type' => $a->type,
                'title' => $a->title,
                'description' => $a->description,
                'created_at' => $a->created_at?->toIso8601String(),
                'user' => $a->user?->name,
            ])->values();

        return Inertia::render('crm/Show', [
            'object' => $this->objectPayload($object),
            'record' => [
                'id' => $record->id,
                'display_name' => $record->display_name,
                'primary_phone' => $record->primary_phone,
                'primary_email' => $record->primary_email,
                'created_at' => $record->created_at?->toIso8601String(),
            ],
            'fields' => $fields->map(fn (CrmField $field) => [
                'id' => $field->id,
                'name' => $field->name,
                'slug' => $field->slug,
                'type' => $field->type,
                'value' => $this->presentValue($field, $values->get($field->id)),
                'visible_when' => data_get($field->config, 'visible_when'),
            ])->values(),
            'callOutcomes' => $callOutcomes,
            'related' => $related,
            'activities' => $activities,
            'canManage' => CrmAccess::can($request->user(), $currentTeam, 'records'),
        ]);
    }

    public function edit(Request $request, Team $currentTeam, CrmRecord $record): Response|JsonResponse
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'records'), 403);
        abort_unless($record->team_id === $currentTeam->id, 404);
        $object = $record->object()->firstOrFail();
        $record->load('values');

        $values = $record->values->keyBy('crm_field_id');

        $payload = [
            'object' => $this->objectPayload($object),
            'fields' => $this->fieldPayload($object),
            'record' => [
                'id' => $record->id,
                'values' => $object->fields()->where('is_active', true)->orderBy('sort_order')->get()->mapWithKeys(function (CrmField $field) use ($values) {
                    $value = $values->get($field->id);

                    return [$field->slug => $this->rawValue($field, $value)];
                })->all(),
            ],
        ];

        if ($request->wantsJson()) {
            return response()->json($payload);
        }

        return Inertia::render('crm/RecordForm', $payload);
    }

    public function update(Request $request, Team $currentTeam, CrmRecord $record, CrmRecordService $service): RedirectResponse
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'records'), 403);
        abort_unless($record->team_id === $currentTeam->id, 404);

        $service->update($record, $request->input('values', []));

        $object = $record->object()->firstOrFail();

        return to_route('crm.objects.show', ['current_team' => $currentTeam->slug, 'objectSlug' => $object->slug]);
    }

    public function destroy(Request $request, Team $currentTeam, CrmRecord $record): RedirectResponse
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'records'), 403);
        abort_unless($record->team_id === $currentTeam->id, 404);

        $object = $record->object()->firstOrFail();
        $record->delete();
        CrmAudit::log($currentTeam->id, $request->user()->id, 'record.deleted', 'crm_record', $record->id, ['object' => $object->slug]);

        return to_route('crm.objects.show', ['current_team' => $currentTeam->slug, 'objectSlug' => $object->slug]);
    }

    public function bulkDestroy(Request $request, Team $currentTeam): RedirectResponse
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'records'), 403);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $records = CrmRecord::query()
            ->where('team_id', $currentTeam->id)
            ->whereIn('id', $data['ids'])
            ->get();

        foreach ($records as $record) {
            $record->delete();
            CrmAudit::log($currentTeam->id, $request->user()->id, 'record.deleted', 'crm_record', $record->id, ['bulk' => true]);
        }

        return back();
    }

    public function mergeWizard(Request $request, Team $currentTeam, CrmRecord $record): Response
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'records'), 403);
        abort_unless($record->team_id === $currentTeam->id, 404);

        $targetId = (int) $request->query('target_id');
        $target = CrmRecord::query()->where('team_id', $currentTeam->id)->findOrFail($targetId);
        abort_unless($target->crm_object_id === $record->crm_object_id && $target->id !== $record->id, 422);

        $object = $record->object()->firstOrFail();
        $fields = $object->fields()->where('is_active', true)->orderBy('sort_order')->get();
        $sourceValues = $record->values()->get()->keyBy('crm_field_id');
        $targetValues = $target->values()->get()->keyBy('crm_field_id');

        return Inertia::render('crm/Merge', [
            'object' => $this->objectPayload($object),
            'source' => ['id' => $record->id, 'display_name' => $record->display_name],
            'target' => ['id' => $target->id, 'display_name' => $target->display_name],
            'fields' => $fields->map(fn ($field) => [
                'id' => $field->id,
                'name' => $field->name,
                'slug' => $field->slug,
                'source' => $this->presentValue($field, $sourceValues->get($field->id)),
                'target' => $this->presentValue($field, $targetValues->get($field->id)),
            ])->values(),
        ]);
    }

    public function merge(Request $request, Team $currentTeam, CrmRecord $record): RedirectResponse
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'records'), 403);
        abort_unless($record->team_id === $currentTeam->id, 404);

        $data = $request->validate([
            'target_id' => ['required', 'integer'],
            'fields' => ['nullable', 'array'],
            'fields.*' => ['in:source,target'],
        ]);
        $target = CrmRecord::query()->where('team_id', $currentTeam->id)->findOrFail($data['target_id']);
        abort_unless($target->id !== $record->id, 422);
        abort_unless($target->crm_object_id === $record->crm_object_id, 422);

        $choices = $data['fields'] ?? [];

        CrmRecordValue::query()->where('crm_record_id', $record->id)->get()->each(function ($value) use ($target, $choices) {
            $choice = $choices[(string) $value->crm_field_id] ?? $choices[$value->crm_field_id] ?? 'target';
            $existing = CrmRecordValue::query()->where('crm_record_id', $target->id)->where('crm_field_id', $value->crm_field_id)->first();
            $payload = [
                'team_id' => $target->team_id,
                'value_string' => $value->value_string,
                'value_text' => $value->value_text,
                'value_number' => $value->value_number,
                'value_decimal' => $value->value_decimal,
                'value_boolean' => $value->value_boolean,
                'value_date' => $value->value_date,
                'value_datetime' => $value->value_datetime,
                'value_json' => $value->value_json,
            ];

            if (! $existing) {
                CrmRecordValue::query()->create($payload + ['crm_record_id' => $target->id, 'crm_field_id' => $value->crm_field_id]);

                return;
            }

            if ($choice === 'source') {
                $existing->fill($payload)->save();
            }
        });

        CrmRecordRelation::query()->where('from_record_id', $record->id)->update(['from_record_id' => $target->id]);
        CrmRecordRelation::query()->where('to_record_id', $record->id)->update(['to_record_id' => $target->id]);
        CrmActivity::query()->where('crm_record_id', $record->id)->update(['crm_record_id' => $target->id]);

        $record->delete();
        CrmAudit::log($currentTeam->id, $request->user()->id, 'record.merged', 'crm_record', $target->id, ['source_id' => $record->id, 'field_choices' => $choices]);

        return to_route('crm.records.show', ['current_team' => $currentTeam->slug, 'record' => $target->id]);
    }

    private function resolveObject(Request $request, Team $team, CrmSchemaService $schema): CrmObject
    {
        $schema->ensureDefaultObject($team);
        $slug = (string) ($request->route('objectSlug') ?: $request->query('object', $request->input('object', '')));
        $objectId = (int) $request->input('object_id', 0);

        if ($slug === '' && $objectId > 0) {
            $byId = $team->crmObjects()->whereKey($objectId)->first();
            if ($byId) {
                $slug = $byId->slug;
            }
        }

        if ($slug === '') {
            $slug = 'contacts';
        }

        return $team->crmObjects()->where('is_active', true)->where('slug', $slug)->first()
            ?? $team->crmObjects()->where('is_active', true)->orderBy('id')->firstOrFail()
            ?? $team->crmObjects()->where('slug', $slug)->first()
            ?? $team->crmObjects()->orderBy('id')->firstOrFail();
    }

    /**
     * @return array{id:int,name:string,slug:string,singular_name:string}
     */
    private function objectPayload(CrmObject $object): array
    {
        return [
            'id' => $object->id,
            'name' => $object->name,
            'slug' => $object->slug,
            'singular_name' => $object->singular_name ?: $object->name,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fieldPayload(CrmObject $object): array
    {
        return $object->fields()->where('is_active', true)->orderBy('sort_order')->get()->map(fn (CrmField $field) => [
            'id' => $field->id,
            'name' => $field->name,
            'slug' => $field->slug,
            'type' => $field->type,
            'is_required' => $field->is_required,
            'show_in_list' => $field->show_in_list,
            'options' => $field->options()->orderBy('sort_order')->get(['label', 'value'])->map(fn ($o) => ['label' => $o->label, 'value' => $o->value])->values(),
            'visible_when' => data_get($field->config, 'visible_when'),
            'section' => data_get($field->config, 'section'),
        ])->values()->all();
    }

    private function presentValue(CrmField $field, mixed $value): mixed
    {
        if (! $value) {
            return null;
        }

        $raw = $this->rawValue($field, $value);
        if (in_array($field->type, [CrmField::TYPE_CHECKBOX, CrmField::TYPE_BOOLEAN], true)) {
            return $raw ? __('Oui') : __('Non');
        }

        if ($field->type === CrmField::TYPE_MULTISELECT && is_array($raw)) {
            return implode(', ', $raw);
        }

        if ($field->type === CrmField::TYPE_CURRENCY && $raw !== null && $raw !== '') {
            return number_format((float) $raw, 2, ',', ' ');
        }

        return $raw;
    }

    private function rawValue(CrmField $field, mixed $value): mixed
    {
        if (! $value) {
            return null;
        }

        return match ($field->type) {
            CrmField::TYPE_TEXTAREA => $value->value_text,
            CrmField::TYPE_NUMBER => $value->value_number,
            CrmField::TYPE_DECIMAL, CrmField::TYPE_CURRENCY => $value->value_decimal,
            CrmField::TYPE_CHECKBOX, CrmField::TYPE_BOOLEAN => (bool) $value->value_boolean,
            CrmField::TYPE_DATE => $value->value_date?->format('Y-m-d'),
            CrmField::TYPE_DATETIME => $value->value_datetime?->format('Y-m-d\TH:i'),
            CrmField::TYPE_MULTISELECT => $value->value_json ?? [],
            default => $value->value_string,
        };
    }
}
