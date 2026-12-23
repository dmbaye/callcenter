<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;

class StoreCrmAutomationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:80'], 'trigger' => ['required', 'string', 'in:record_created,call_outcome'], 'action' => ['required', 'string', 'in:create_activity'], 'crm_object_id' => ['nullable', 'integer'], 'title' => ['nullable', 'string', 'max:120'], 'outcome_equals' => ['nullable', 'string', 'max:60']];
    }
}
