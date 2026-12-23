<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class DialplanKeyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'context' => ['required', 'string', 'max:60'],
            'exten' => ['required', 'string', 'max:60'],
            'priority' => ['required', 'integer', 'between:1,999'],
        ];
    }
}
