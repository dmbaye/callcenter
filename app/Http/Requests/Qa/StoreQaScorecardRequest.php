<?php

namespace App\Http\Requests\Qa;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreQaScorecardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'pass_threshold' => ['required', 'numeric', 'min:0', 'max:100'],
            'notify_supervisor_on_autofail' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'topics' => ['required', 'array', 'min:1'],
            'topics.*.name' => ['required', 'string', 'max:120'],
            'topics.*.description' => ['nullable', 'string', 'max:2000'],
            'topics.*.weight_percent' => ['required', 'numeric', 'min:0.01', 'max:100'],
            'topics.*.sort_order' => ['nullable', 'integer', 'min:0'],
            'topics.*.criteria' => ['required', 'array', 'min:1'],
            'topics.*.criteria.*.label' => ['required', 'string', 'max:255'],
            'topics.*.criteria.*.help_text' => ['nullable', 'string', 'max:2000'],
            'topics.*.criteria.*.type' => ['required', Rule::in(['boolean', 'scale_1_5', 'multiple_choice'])],
            'topics.*.criteria.*.options_json' => ['nullable', 'array'],
            'topics.*.criteria.*.options_json.*.label' => ['required_with:topics.*.criteria.*.options_json', 'string', 'max:120'],
            'topics.*.criteria.*.options_json.*.points' => ['required_with:topics.*.criteria.*.options_json', 'numeric', 'min:0'],
            'topics.*.criteria.*.max_points' => ['required', 'numeric', 'min:0.01', 'max:9999.99'],
            'topics.*.criteria.*.is_auto_fail' => ['sometimes', 'boolean'],
            'topics.*.criteria.*.sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
