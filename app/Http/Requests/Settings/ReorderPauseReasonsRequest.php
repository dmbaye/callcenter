<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReorderPauseReasonsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $team = $this->user()?->currentTeam;

        return [
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', Rule::exists('pause_reasons', 'id')->where('team_id', $team?->id)],
        ];
    }

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        return array_values($this->validated('ids'));
    }
}
