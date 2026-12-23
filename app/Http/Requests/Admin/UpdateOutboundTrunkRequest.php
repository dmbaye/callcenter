<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOutboundTrunkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'trunk' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9_.-]+$/'],
        ];
    }
}
