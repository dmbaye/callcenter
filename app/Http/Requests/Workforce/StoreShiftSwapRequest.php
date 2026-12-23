<?php

namespace App\Http\Requests\Workforce;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreShiftSwapRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $team = $this->route('current_team');

        return [
            'requester_assignment_id' => ['required', 'integer'],
            'counterparty_id' => ['required', 'integer', Rule::exists('team_members', 'user_id')->where('team_id', $team?->id)],
            'counterparty_assignment_id' => ['nullable', 'integer'],
            'message' => ['nullable', 'string', 'max:500'],
        ];
    }
}
