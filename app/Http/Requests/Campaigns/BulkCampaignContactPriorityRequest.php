<?php

namespace App\Http\Requests\Campaigns;

use Illuminate\Foundation\Http\FormRequest;

class BulkCampaignContactPriorityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'priority' => ['required', 'integer', 'min:0', 'max:100'],
            'country' => ['nullable', 'string', 'max:120'],
            'region' => ['nullable', 'string', 'max:120'],
            'cercle' => ['nullable', 'string', 'max:120'],
            'commune' => ['nullable', 'string', 'max:120'],
        ];
    }
}
