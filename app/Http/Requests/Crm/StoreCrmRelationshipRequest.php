<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;

class StoreCrmRelationshipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from_object_id' => ['required', 'integer'],
            'to_object_id' => ['required', 'integer', 'different:from_object_id'],
            'name' => ['required', 'string', 'max:80'],
        ];
    }
}
