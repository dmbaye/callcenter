<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class PjsipDestroyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['extension' => ['required', 'string', 'regex:/^\d{2,20}$/', 'not_regex:/^00/']];
    }
}
