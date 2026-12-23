<?php

namespace App\Http\Requests\Settings;

use App\Models\PauseReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PauseReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $team = $this->user()?->currentTeam;
        /** @var PauseReason|null $reason */
        $reason = $this->route('reason');

        return [
            'name' => [
                'required',
                'string',
                'max:60',
                Rule::unique('pause_reasons', 'name')->where('team_id', $team?->id)->ignore($reason?->id),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'Ce motif existe déjà.',
        ];
    }

    public function name(): string
    {
        return trim((string) $this->validated('name'));
    }
}
