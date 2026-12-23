<?php

namespace App\Http\Requests\Workforce;

use Illuminate\Foundation\Http\FormRequest;

class WeekActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['week' => ['required', 'date_format:Y-m-d']];
    }

    public function week(): string
    {
        return (string) $this->validated('week');
    }
}
