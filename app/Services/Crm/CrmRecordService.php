<?php

namespace App\Services\Crm;

use App\Models\CrmActivity;
use App\Models\CrmAutomation;
use App\Models\CrmAutomationRun;
use App\Models\CrmField;
use App\Models\CrmObject;
use App\Models\CrmRecord;
use App\Models\CrmRecordValue;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CrmRecordService
{
    /**
     * @param  array<string, mixed>  $values
     */
    public function create(
        CrmObject $object,
        array $values,
        ?int $userId = null,
    ): CrmRecord {
        return DB::transaction(function () use ($object, $values, $userId): CrmRecord {
            $fields = $object->fields()->where('is_active', true)->get();
            $prepared = $this->prepareValues($object, $fields->all(), $values);

            $record = CrmRecord::query()->create([
                'team_id' => $object->team_id,
                'crm_object_id' => $object->id,
                'display_name' => $this->displayName($fields->all(), $prepared),
                'primary_phone' => $this->normalizePhone($this->firstBySlugs($fields->all(), $prepared, ['phone', 'mobile', 'telephone', 'numero', 'numero_de_telephone'])),
                'primary_email' => $this->firstBySlugs($fields->all(), $prepared, ['email', 'courriel']),
                'created_by' => $userId,
                'owner_id' => $userId,
            ]);

            $this->syncValues($record, $fields->all(), $prepared);
            CrmAudit::log($object->team_id, $userId, 'record.created', 'crm_record', $record->id, ['object' => $object->slug]);
            $this->runAutomations($object->team_id, $object->id, 'record_created', $record->id, $userId);

            return $record->load('values');
        });
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function update(
        CrmRecord $record,
        array $values,
    ): CrmRecord {
        return DB::transaction(function () use ($record, $values): CrmRecord {
            $object = $record->object()->firstOrFail();
            $fields = $object->fields()->where('is_active', true)->get();
            $prepared = $this->prepareValues($object, $fields->all(), $values, $record);

            $record->forceFill([
                'display_name' => $this->displayName($fields->all(), $prepared),
                'primary_phone' => $this->normalizePhone($this->firstBySlugs($fields->all(), $prepared, ['phone', 'mobile', 'telephone', 'numero', 'numero_de_telephone'])),
                'primary_email' => $this->firstBySlugs($fields->all(), $prepared, ['email', 'courriel']),
            ])->save();

            $this->syncValues($record, $fields->all(), $prepared);
            CrmAudit::log($record->team_id, null, 'record.updated', 'crm_record', $record->id, ['object' => $object->slug]);

            return $record->load('values');
        });
    }

    /**
     * @param  list<CrmField>  $fields
     * @param  array<string, mixed>  $values
     * @return array<int, mixed>
     */
    public function prepareValues(
        CrmObject $object,
        array $fields,
        array $values,
        ?CrmRecord $record = null,
    ): array {
        $prepared = [];
        $errors = [];

        foreach ($fields as $field) {
            $raw = Arr::get($values, $field->slug);
            $value = $this->normalizeValue($field, $raw);

            if ($field->is_required && $this->isEmpty($value)) {
                $errors[$field->slug] = __('This field is required.');

                continue;
            }

            if ($this->isEmpty($value)) {
                $prepared[$field->id] = null;

                continue;
            }

            if ($field->type === CrmField::TYPE_EMAIL && filter_var((string) $value, FILTER_VALIDATE_EMAIL) === false) {
                $errors[$field->slug] = __('Enter a valid email address.');

                continue;
            }

            if (in_array($field->type, [CrmField::TYPE_SELECT, CrmField::TYPE_PICKLIST], true)) {
                $allowed = $field->relationLoaded('options')
                    ? $field->options->pluck('value')->all()
                    : $field->options()->pluck('value')->all();
                if ($allowed !== [] && ! in_array((string) $value, $allowed, true)) {
                    $errors[$field->slug] = __('Select a valid option.');

                    continue;
                }
            }

            if ($field->type === CrmField::TYPE_MULTISELECT) {
                $allowed = $field->relationLoaded('options')
                    ? $field->options->pluck('value')->all()
                    : $field->options()->pluck('value')->all();
                $selected = is_array($value) ? array_values($value) : [];
                if ($allowed !== [] && array_diff($selected, $allowed) !== []) {
                    $errors[$field->slug] = __('Select valid options.');

                    continue;
                }
            }

            if ($field->type === CrmField::TYPE_URL && filter_var((string) $value, FILTER_VALIDATE_URL) === false) {
                $errors[$field->slug] = __('Enter a valid URL.');

                continue;
            }

            if ($field->is_unique) {
                $column = $this->columnFor($field);
                $query = CrmRecordValue::query()
                    ->where('team_id', $object->team_id)
                    ->where('crm_field_id', $field->id)
                    ->where($column, $value);

                if ($record) {
                    $query->where('crm_record_id', '!=', $record->id);
                }

                if ($query->exists()) {
                    $errors[$field->slug] = __('This value is already used.');

                    continue;
                }
            }

            $prepared[$field->id] = $value;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $prepared;
    }

    /**
     * @param  list<CrmField>  $fields
     * @param  array<int, mixed>  $prepared
     */
    private function syncValues(
        CrmRecord $record,
        array $fields,
        array $prepared,
    ): void {
        foreach ($fields as $field) {
            $value = $prepared[$field->id] ?? null;
            $payload = [
                'team_id' => $record->team_id,
                'value_string' => null,
                'value_text' => null,
                'value_number' => null,
                'value_decimal' => null,
                'value_boolean' => null,
                'value_date' => null,
                'value_datetime' => null,
                'value_json' => null,
            ];

            if (! $this->isEmpty($value)) {
                $payload[$this->columnFor($field)] = $value;
            }

            CrmRecordValue::query()->updateOrCreate(
                [
                    'crm_record_id' => $record->id,
                    'crm_field_id' => $field->id,
                ],
                $payload,
            );
        }
    }

    public function columnFor(CrmField $field): string
    {
        return match ($field->type) {
            CrmField::TYPE_TEXTAREA => 'value_text',
            CrmField::TYPE_NUMBER => 'value_number',
            CrmField::TYPE_DECIMAL, CrmField::TYPE_CURRENCY => 'value_decimal',
            CrmField::TYPE_CHECKBOX, CrmField::TYPE_BOOLEAN => 'value_boolean',
            CrmField::TYPE_DATE => 'value_date',
            CrmField::TYPE_DATETIME => 'value_datetime',
            CrmField::TYPE_MULTISELECT => 'value_json',
            default => 'value_string',
        };
    }

    public function normalizeValue(
        CrmField $field,
        mixed $value,
    ): mixed {
        if ($value === '' || $value === null) {
            return null;
        }

        return match ($field->type) {
            CrmField::TYPE_NUMBER => is_numeric($value) ? (int) $value : $value,
            CrmField::TYPE_DECIMAL, CrmField::TYPE_CURRENCY => is_numeric($value)
                ? (float) $value
                : $value,
            CrmField::TYPE_CHECKBOX, CrmField::TYPE_BOOLEAN => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false,
            CrmField::TYPE_PHONE => $this->normalizePhone((string) $value),
            CrmField::TYPE_EMAIL => mb_strtolower(trim((string) $value)),
            CrmField::TYPE_URL, CrmField::TYPE_IMAGE => trim((string) $value),
            CrmField::TYPE_MULTISELECT => is_array($value) ? array_values(array_filter($value, fn ($v) => $v !== '' && $v !== null)) : (is_string($value) && $value !== '' ? [$value] : []),
            default => is_string($value) ? trim($value) : $value,
        };
    }

    private function runAutomations(
        int $teamId,
        int $objectId,
        string $trigger,
        int $recordId,
        ?int $userId,
        array $context = [],
    ): void {
        $automations = CrmAutomation::query()
            ->where('team_id', $teamId)
            ->where('is_active', true)
            ->where('trigger', $trigger)
            ->where(fn ($q) => $q->whereNull('crm_object_id')->orWhere('crm_object_id', $objectId))
            ->get();

        foreach ($automations as $automation) {
            $conditionValue = trim((string) ($automation->config['outcome_equals'] ?? ''));
            if ($trigger === 'call_outcome' && $conditionValue !== '' && ($context['outcome'] ?? null) !== $conditionValue) {
                CrmAutomationRun::query()->create([
                    'team_id' => $teamId,
                    'crm_automation_id' => $automation->id,
                    'crm_record_id' => $recordId,
                    'trigger' => $trigger,
                    'status' => 'skipped',
                    'meta' => ['reason' => 'condition_not_matched', 'context' => $context],
                ]);

                continue;
            }

            if ($automation->action === 'create_activity') {
                CrmActivity::query()->create([
                    'team_id' => $teamId,
                    'crm_record_id' => $recordId,
                    'user_id' => $userId,
                    'type' => 'automation',
                    'title' => (string) ($automation->config['title'] ?? $automation->name),
                    'description' => (string) ($automation->config['description'] ?? null),
                    'meta' => ['automation_id' => $automation->id, 'trigger' => $trigger, 'context' => $context],
                ]);
            }

            CrmAutomationRun::query()->create([
                'team_id' => $teamId,
                'crm_automation_id' => $automation->id,
                'crm_record_id' => $recordId,
                'trigger' => $trigger,
                'status' => 'success',
                'meta' => ['context' => $context],
            ]);
        }
    }

    public function runCallOutcomeAutomations(
        int $teamId,
        int $objectId,
        int $recordId,
        ?int $userId,
        string $outcome,
    ): void {
        $this->runAutomations($teamId, $objectId, 'call_outcome', $recordId, $userId, ['outcome' => $outcome]);
    }

    public function normalizePhone(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $trimmed = trim($value);
        $plus = str_starts_with($trimmed, '+') ? '+' : '';
        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';

        if ($digits === '') {
            return null;
        }

        return $plus.$digits;
    }

    private function isEmpty(mixed $value): bool
    {
        if (is_array($value)) {
            return $value === [];
        }

        return $value === null || $value === '';
    }

    /**
     * @param  list<CrmField>  $fields
     * @param  array<int, mixed>  $prepared
     */
    private function displayName(
        array $fields,
        array $prepared,
    ): ?string {
        $name = $this->firstBySlugs($fields, $prepared, [
            'name',
            'full_name',
            'nom',
            'nom_complet',
            'company_name',
        ]);
        if ($name !== null) {
            return $name;
        }

        foreach ($fields as $field) {
            $value = $prepared[$field->id] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    /**
     * @param  list<CrmField>  $fields
     * @param  array<int, mixed>  $prepared
     * @param  list<string>  $slugs
     */
    private function firstBySlugs(
        array $fields,
        array $prepared,
        array $slugs,
    ): ?string {
        foreach ($fields as $field) {
            if (! in_array($field->slug, $slugs, true)) {
                continue;
            }

            $value = $prepared[$field->id] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }
}
