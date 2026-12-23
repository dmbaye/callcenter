<?php

namespace App\Http\Requests\Workforce;

use Illuminate\Foundation\Http\FormRequest;

class UpdateLeaveTypesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'types' => ['required', 'array', 'min:1', 'max:20'],
            'types.*.id' => ['nullable', 'integer'],
            'types.*.code' => ['required', 'string', 'max:20', 'alpha_dash', 'distinct'],
            'types.*.name' => ['required', 'string', 'max:60'],
            'types.*.paid' => ['boolean'],
            'types.*.annual_days' => ['nullable', 'numeric', 'min:0', 'max:366'],
            'types.*.active' => ['boolean'],
        ];
    }
}
