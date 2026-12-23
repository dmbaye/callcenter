<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class UpdateWrapUpOutcomesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'outcomes' => ['required', 'array', 'min:1', 'max:30'],
            'outcomes.*.label' => ['required', 'string', 'max:60'],
            'outcomes.*.value' => ['nullable', 'string', 'max:60'],
        ];
    }

    /**
     * @return list<array{label:string,value?:string|null}>
     */
    public function outcomes(): array
    {
        return $this->validated('outcomes');
    }
}
