<?php

namespace App\Http\Requests\Crm;

use App\Models\CrmField;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCrmFieldRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'type' => ['required', 'string', Rule::in(CrmField::TYPES)],
            'is_required' => ['boolean'],
            'is_unique' => ['boolean'],
            'is_searchable' => ['boolean'],
            'show_in_list' => ['boolean'],
            'options' => ['nullable', 'array'],
            'options.*' => ['string', 'max:80'],
            'visible_when' => ['nullable', 'string', 'max:120'],
            'section' => ['nullable', 'string', 'max:60'],
        ];
    }
}
