<?php

namespace App\Http\Requests\Crm;

use App\Models\CrmField;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCrmObjectFullRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'singular_name' => ['nullable', 'string', 'max:80'],
            'plural_name' => ['nullable', 'string', 'max:80'],
            'icon' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:255'],
            'fields' => ['required', 'array', 'min:1'],
            'fields.*.id' => ['nullable', 'integer'],
            'fields.*.label' => ['required', 'string', 'max:80'],
            'fields.*.name' => ['nullable', 'string', 'max:80'],
            'fields.*.type' => ['required', 'string', 'in:'.implode(',', CrmField::TYPES)],
            'fields.*.description' => ['nullable', 'string', 'max:255'],
            'fields.*.placeholder' => ['nullable', 'string', 'max:120'],
            'fields.*.is_required' => ['sometimes', 'boolean'],
            'fields.*.is_unique' => ['sometimes', 'boolean'],
            'fields.*.default_value' => ['nullable'],
            'fields.*.options' => ['nullable', 'array'],
            'fields.*.options.*' => ['nullable', 'string', 'max:120'],
            'fields.*.config' => ['nullable', 'array'],
            'relations' => ['nullable', 'array'],
            'relations.*.id' => ['nullable', 'integer'],
            'relations.*.name' => ['required', 'string', 'max:80'],
            'relations.*.to_object_id' => ['required', 'integer'],
        ];
    }
}
