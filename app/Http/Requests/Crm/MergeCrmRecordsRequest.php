<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;

class MergeCrmRecordsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['target_id' => ['required', 'integer'], 'fields' => ['nullable', 'array'], 'fields.*' => ['in:source,target']];
    }
}
