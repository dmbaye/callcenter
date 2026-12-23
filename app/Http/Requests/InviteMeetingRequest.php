<?php

namespace App\Http\Requests;

use App\Models\Team;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InviteMeetingRequest extends FormRequest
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
            'invitees' => ['required', 'array', 'min:1', 'max:100'],
            'invitees.*' => ['integer', Rule::exists('team_members', 'user_id')->where('team_id', $team?->id)],
        ];
    }
}
