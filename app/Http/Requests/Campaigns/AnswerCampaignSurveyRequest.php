<?php

namespace App\Http\Requests\Campaigns;

use Illuminate\Foundation\Http\FormRequest;

class AnswerCampaignSurveyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'answers' => ['present', 'array'],
            'complete' => ['boolean'],
            'attempt_id' => ['nullable', 'integer'],
        ];
    }
}
