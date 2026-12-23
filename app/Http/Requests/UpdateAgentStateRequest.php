<?php

namespace App\Http\Requests;

use App\Enums\AgentState;
use App\Models\Team;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAgentStateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var Team|null $team */
        $team = $this->route('current_team');

        return [
            'state' => ['required', Rule::enum(AgentState::class)],
            'reason_id' => [
                'nullable',
                'integer',
                Rule::exists('pause_reasons', 'id')->where('team_id', $team?->id),
            ],
        ];
    }
}
