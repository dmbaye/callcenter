<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class QueueAgentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'agents' => ['present', 'array'],
            'agents.*' => ['integer', 'between:0,9'],
        ];
    }

    /**
     * @return array<int, int>
     */
    public function agents(): array
    {
        return array_map('intval', $this->validated('agents'));
    }
}
