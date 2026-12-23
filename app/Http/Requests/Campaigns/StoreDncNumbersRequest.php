<?php

namespace App\Http\Requests\Campaigns;

use Illuminate\Foundation\Http\FormRequest;

class StoreDncNumbersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'numbers' => ['required', 'string', 'max:200000'],
            'reason' => ['nullable', 'string', 'max:160'],
        ];
    }
}
