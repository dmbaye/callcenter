<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StartMonitoringRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['agent' => ['required', 'integer']];
    }

    public function agentId(): int
    {
        return (int) $this->validated('agent');
    }
}
