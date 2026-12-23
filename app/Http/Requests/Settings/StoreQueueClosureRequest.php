<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class StoreQueueClosureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date', 'after_or_equal:today', 'before:+1 year'],
            'label' => ['nullable', 'string', 'max:120'],
            'all_queues' => ['boolean'],
        ];
    }
}
