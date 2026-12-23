<?php

namespace App\Http\Requests\Workforce;

use App\Models\ShiftTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateShiftTemplatesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'templates' => ['required', 'array', 'min:1', 'max:12'],
            'templates.*.id' => ['nullable', 'integer'],
            'templates.*.code' => ['required', 'string', 'max:10', 'distinct'],
            'templates.*.name' => ['required', 'string', 'max:60'],
            'templates.*.start_time' => ['required', 'date_format:H:i'],
            'templates.*.end_time' => ['required', 'date_format:H:i'],
            'templates.*.break_minutes' => ['required', 'integer', 'min:0', 'max:240'],
            'templates.*.min_agents' => ['required', 'integer', 'min:0', 'max:500'],
            'templates.*.color' => ['required', Rule::in(ShiftTemplate::COLORS)],
            'templates.*.active' => ['boolean'],
        ];
    }
}
