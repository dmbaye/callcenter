<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;

class StoreCrmViewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:60'], 'object_id' => ['required', 'integer'], 'is_shared' => ['boolean'], 'config' => ['nullable', 'array']];
    }
}
