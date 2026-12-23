<?php

namespace App\Http\Requests;

use App\Enums\AgentState;
use App\Models\Team;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AgentLogFilterRequest extends FormRequest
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
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'agent' => [
                'nullable',
                'integer',
                Rule::exists('team_members', 'user_id')->where('team_id', $team?->id),
            ],
            'state' => ['nullable', Rule::enum(AgentState::class)],
            'per_page' => ['nullable', 'integer', 'in:10,15,25,50'],
        ];
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        return $this->validated();
    }
}
