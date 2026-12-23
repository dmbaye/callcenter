<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;

class StoreCrmObjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:80'], 'singular_name' => ['nullable', 'string', 'max:80'], 'plural_name' => ['nullable', 'string', 'max:80'], 'icon' => ['nullable', 'string', 'max:60'], 'description' => ['nullable', 'string', 'max:255']];
    }
}
