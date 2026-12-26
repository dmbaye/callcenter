<?php

namespace App\Services\Reporting;

use App\Models\CallOutcome;
use App\Models\CrmField;
use App\Models\CrmObject;
use App\Models\CrmRecord;
use App\Models\Team;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CrmOutcomeReportService
{
    /**
     * @param  array<string,mixed>  $filters
     * @return array{summary:array<string,mixed>,outcomes:list<array<string,mixed>>,mappedOutcomes:list<array<string,mixed>>,objects:list<array<string,mixed>>,fieldBreakdown:list<array<string,mixed>>,fieldOptions:list<array<string,mixed>>}
     */
    public function overview(
        Team $team,
        array $filters,
    ): array {
        [$from, $to] = $this->range($filters);
        $groupFieldId = isset($filters['field_id']) && is_numeric($filters['field_id'])
            ? (int) $filters['field_id']
            : null;

        $outcomes = CallOutcome::query()
            ->where('team_id', $team->id)
            ->whereBetween('started_at', [$from, $to])
            ->selectRaw('outcome, COUNT(*) as count')
            ->groupBy('outcome')
            ->orderByDesc('count')
            ->get()
            ->map(fn ($r) => ['outcome' => (string) $r->outcome, 'count' => (int) $r->count])
            ->values()
            ->all();

        $mappings = ReportingSettings::outcomeMappings($team);
        $mapped = collect($outcomes)
            ->groupBy(fn ($row) => $mappings[$row['outcome']] ?? 'uncategorized')
            ->map(fn ($rows, $category) => ['category' => (string) $category, 'count' => (int) collect($rows)->sum('count')])
            ->sortByDesc('count')
            ->values()
            ->all();

        $objects = CrmObject::query()
            ->where('team_id', $team->id)
            ->withCount(['records as records_count' => fn ($q) => $q->whereBetween('created_at', [$from, $to])])
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'singular_name'])
            ->map(fn ($o) => [
                'id' => $o->id,
                'name' => $o->singular_name ?: $o->name,
                'slug' => $o->slug,
                'records_created' => (int) $o->records_count,
            ])->values()->all();

        $fieldOptions = CrmField::query()
            ->where('team_id', $team->id)
            ->whereIn('type', [CrmField::TYPE_SELECT, CrmField::TYPE_PICKLIST, CrmField::TYPE_BOOLEAN, CrmField::TYPE_TEXT])
            ->where('is_active', true)
            ->orderBy('label')
            ->get(['id', 'crm_object_id', 'label', 'name', 'type'])
            ->map(fn ($f) => ['id' => $f->id, 'label' => $f->label ?: $f->name, 'type' => $f->type])
            ->values()->all();

        $fieldBreakdown = $groupFieldId
            ? $this->fieldBreakdown($team, $groupFieldId, $from, $to)
            : [];

        $summary = [
            'outcomes_total' => array_sum(array_column($outcomes, 'count')),
            'records_created' => (int) CrmRecord::query()->where('team_id', $team->id)->whereBetween('created_at', [$from, $to])->count(),
            'objects' => count($objects),
        ];

        return [
            'summary' => $summary,
            'outcomes' => $outcomes,
            'mappedOutcomes' => $mapped,
            'objects' => $objects,
            'fieldBreakdown' => $fieldBreakdown,
            'fieldOptions' => $fieldOptions,
        ];
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function fieldBreakdown(
        Team $team,
        int $fieldId,
        Carbon $from,
        Carbon $to,
    ): array {
        $field = CrmField::query()
            ->where('team_id', $team->id)
            ->where('id', $fieldId)
            ->first();
        if (! $field) {
            return [];
        }

        $valueColumn = match ($field->type) {
            CrmField::TYPE_NUMBER, CrmField::TYPE_DECIMAL, CrmField::TYPE_CURRENCY => 'value_number',
            CrmField::TYPE_BOOLEAN, CrmField::TYPE_CHECKBOX => 'value_boolean',
            CrmField::TYPE_DATE => 'value_date',
            CrmField::TYPE_DATETIME => 'value_datetime',
            default => 'value_string',
        };

        return DB::table('crm_record_values')
            ->join('crm_records', 'crm_records.id', '=', 'crm_record_values.crm_record_id')
            ->where('crm_record_values.team_id', $team->id)
            ->where('crm_record_values.crm_field_id', $fieldId)
            ->whereBetween('crm_records.created_at', [$from, $to])
            ->whereNull('crm_records.deleted_at')
            ->selectRaw("COALESCE(CAST($valueColumn AS CHAR), '(vide)') as value, COUNT(*) as count")
            ->groupBy('value')
            ->orderByDesc('count')
            ->limit(20)
            ->get()
            ->map(fn ($r) => ['value' => (string) $r->value, 'count' => (int) $r->count])
            ->values()
            ->all();
    }

    /**
     * @param  array<string,mixed>  $filters
     * @return array{0:Carbon,1:Carbon}
     */
    private function range(array $filters): array
    {
        $to = ! empty($filters['to'])
            ? Carbon::parse((string) $filters['to'])->endOfDay()
            : now();
        $from = ! empty($filters['from'])
            ? Carbon::parse((string) $filters['from'])->startOfDay()
            : $to->copy()->subDays(29)->startOfDay();
        if ($from->gt($to)) {
            [$from, $to] = [
                $to->copy()->startOfDay(),
                $from->copy()->endOfDay(),
            ];
        }

        return [$from, $to];
    }
}
