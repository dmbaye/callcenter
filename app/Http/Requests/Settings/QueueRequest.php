<?php

namespace App\Http\Requests\Settings;

use App\Enums\RouteDestination;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QueueRequest extends FormRequest
{
    /** @var list<string> */
    public const STRATEGIES = ['ringall', 'roundrobin', 'leastrecent', 'fewestcalls', 'random', 'rrmemory', 'linear', 'wrandom'];

    private const SOUND = ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_\/.-]+$/'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $own = 'moh_'.$this->user()?->currentTeam?->asterisk_key;

        return [
            'id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:60'],
            'strategy' => ['nullable', Rule::in(self::STRATEGIES)],
            'servicelevel' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'timeout' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'retry' => ['nullable', 'integer', 'min:0', 'max:99'],
            'wrapuptime' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'maxlen' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'weight' => ['nullable', 'integer', 'min:0', 'max:99'],
            'musiconhold' => ['nullable', 'string', 'max:60', 'regex:/^[\w-]+$/', function (string $attribute, mixed $value, \Closure $fail) use ($own): void {
                if (is_string($value) && str_starts_with($value, 'moh_') && $value !== $own) {
                    $fail(__('This hold music belongs to another organization.'));
                }
            }],
            'joinempty' => ['nullable', Rule::in(['yes', 'no'])],
            'leavewhenempty' => ['nullable', Rule::in(['yes', 'no'])],
            'ringinuse' => ['nullable', Rule::in(['yes', 'no'])],
            'announce_position' => ['nullable', Rule::in(['yes', 'no', 'more', 'limit'])],
            'announce_holdtime' => ['nullable', Rule::in(['yes', 'no', 'once'])],
            'announce_frequency' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'periodic_announce' => self::SOUND,
            'periodic_announce_frequency' => ['nullable', 'integer', 'min:0', 'max:3600'],
            'announce' => self::SOUND,
            'max_wait' => ['nullable', 'integer', 'min:10', 'max:3600'],
            'overflow_type' => ['nullable', Rule::enum(RouteDestination::class)],
            'overflow_target' => ['nullable'],
            'callback_offer' => ['boolean'],
            'survey_enabled' => ['boolean'],
            'emergency_closed' => ['boolean'],
            'emergency_sound' => self::SOUND,
            'closed_sound' => self::SOUND,
            'record_calls' => ['boolean'],
            'recording_notice' => ['boolean'],
            'recording_notice_sound' => ['nullable', 'string', 'max:160', 'regex:/^[A-Za-z0-9_\/.\-]+$/'],
            'survey_prompt_sound' => ['nullable', 'string', 'max:160', 'regex:/^[A-Za-z0-9_\/.\-]+$/'],
            'survey_thanks_sound' => ['nullable', 'string', 'max:160', 'regex:/^[A-Za-z0-9_\/.\-]+$/'],
        ];
    }

    /**
     * Keep only keys actually sent (partial saves per tab).
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $data = $this->validated();

        return array_intersect_key($data, $this->all());
    }
}
