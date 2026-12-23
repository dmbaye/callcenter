<?php

namespace App\Http\Requests\Campaigns;

use Illuminate\Foundation\Http\FormRequest;

class DisposeCampaignAttemptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'disposition_id' => ['required', 'integer'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'callback_at' => ['nullable', 'date'],
        ];
    }
}
