<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;

class LinkCrmRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'relationship_id' => ['required', 'integer'],
            'to_record_id' => ['required', 'integer'],
        ];
    }
}
