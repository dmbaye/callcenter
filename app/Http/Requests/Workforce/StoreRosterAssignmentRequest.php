<?php

namespace App\Http\Requests\Workforce;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRosterAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $team = $this->route('current_team');

        return [
            'user_id' => ['required', 'integer', Rule::exists('team_members', 'user_id')->where('team_id', $team?->id)],
            'shift_template_id' => ['required', 'integer', Rule::exists('shift_templates', 'id')->where('team_id', $team?->id)->where('active', true)],
            'dates' => ['required', 'array', 'min:1', 'max:31'],
            'dates.*' => ['date_format:Y-m-d'],
        ];
    }
}
