<?php

namespace App\Http\Requests\Campaigns;

use App\Enums\DialMode;
use App\Enums\DispositionOutcome;
use App\Models\Campaign;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $team = $this->route('current_team');

        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'dial_mode' => ['required', Rule::enum(DialMode::class)],
            'dial_ratio' => ['required', 'numeric', 'min:1', 'max:5'],
            'max_abandon_rate' => ['required', 'numeric', 'min:0', 'max:30'],
            'max_lines' => ['nullable', 'integer', 'min:1', 'max:500'],
            'caller_id' => ['nullable', 'string', 'max:40', 'regex:/^\+?[0-9 ]{3,20}$/'],
            'dial_prefix' => ['nullable', 'string', 'max:10', 'regex:/^[0-9+*#]*$/'],
            'ring_timeout' => ['required', 'integer', 'min:10', 'max:90'],
            'queue_timeout' => ['required', 'integer', 'min:2', 'max:120'],
            'wrapup_seconds' => ['required', 'integer', 'min:0', 'max:600'],
            'amd_enabled' => ['boolean'],
            'voicemail_sound' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_\/.-]+$/'],
            'abandon_sound' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_\/.-]+$/'],
            'max_attempts' => ['required', 'integer', 'min:1', 'max:20'],
            'retry_minutes' => ['required', 'array'],
            'retry_minutes.*' => ['integer', 'min:0', 'max:43200'],
            'timezone' => ['required', 'timezone'],
            'schedule.days' => ['required', 'array', 'min:1'],
            'schedule.days.*' => ['integer', 'between:1,7'],
            'schedule.start' => ['required', 'date_format:H:i'],
            'schedule.end' => ['required', 'date_format:H:i', 'after:schedule.start'],
            'script' => ['nullable', 'string', 'max:20000'],
            'agent_ids' => ['array'],
            'agent_ids.*' => ['integer', Rule::exists('team_members', 'user_id')->where('team_id', $team?->id)],
            'dispositions' => ['required', 'array', 'min:1', 'max:30'],
            'dispositions.*.id' => ['nullable', 'integer'],
            'dispositions.*.label' => ['required', 'string', 'max:80'],
            'dispositions.*.outcome' => ['required', Rule::enum(DispositionOutcome::class)],
            'dispositions.*.retry_minutes' => ['nullable', 'integer', 'min:1', 'max:43200'],
        ];
    }

    /**
     * @return array{0: array<string, mixed>, 1: list<int>, 2: list<array<string, mixed>>}
     */
    public function payload(): array
    {
        $data = $this->validated();
        $fields = collect($data)->except(['agent_ids', 'dispositions', 'retry_minutes', 'schedule'])->all();
        $fields['retry_minutes'] = array_intersect_key(array_map('intval', $data['retry_minutes']), Campaign::DEFAULT_RETRY_MINUTES);
        $fields['schedule'] = [
            'days' => array_values(array_unique(array_map('intval', $data['schedule']['days']))),
            'start' => $data['schedule']['start'],
            'end' => $data['schedule']['end'],
        ];
        $fields['amd_enabled'] = (bool) ($data['amd_enabled'] ?? false);
        $fields['caller_id'] = isset($data['caller_id']) ? str_replace(' ', '', $data['caller_id']) : null;

        return [$fields, array_map('intval', $data['agent_ids'] ?? []), $data['dispositions']];
    }
}
