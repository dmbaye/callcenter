<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PjsipEndpointRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $team = $this->user()?->currentTeam;
        $creating = str_ends_with((string) $this->route()?->getName(), '.store');

        return [
            'extension' => ['required', 'string', 'regex:/^\d{2,20}$/', 'not_regex:/^00/'],
            'user_id' => ['nullable', 'integer', Rule::exists('team_members', 'user_id')->where('team_id', $team?->id)],
            'transport' => [$creating ? 'required' : 'nullable', 'string', 'max:40', 'regex:/^[\w.-]+$/'],
            'allow' => [$creating ? 'required' : 'nullable', 'string', 'max:80', 'regex:/^[a-z0-9_,]+$/i'],
            'password' => [$creating ? 'required' : 'nullable', 'string', 'min:8', 'max:80'],
            'max_contacts' => ['nullable', 'integer', 'between:1,10'],
            'allow_outbound' => ['nullable', 'boolean'],
            'outbound_quota_minutes' => ['nullable', 'integer', 'min:0', 'max:525600'],
        ];
    }
}
