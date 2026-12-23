<?php

namespace App\Http\Requests\Workforce;

use Illuminate\Foundation\Http\FormRequest;

class RespondShiftSwapRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['accept' => ['required', 'boolean']];
    }

    public function accepted(): bool
    {
        return (bool) $this->validated('accept');
    }
}
