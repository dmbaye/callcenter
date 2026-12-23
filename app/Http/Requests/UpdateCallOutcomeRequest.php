<?php

namespace App\Http\Requests;

use App\Models\Team;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCallOutcomeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var Team|null $team */
        $team = $this->route('current_team');
        $values = $team ? array_values(array_map(fn (array $o) => $o['value'], $team->wrapUpOutcomes())) : [];

        return [
            'outcome' => ['required', 'string', Rule::in($values)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
