<?php

namespace App\Http\Requests\Qa;

use App\Models\QaEvaluation;
use Illuminate\Foundation\Http\FormRequest;

class UpdateQaEvaluationRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var QaEvaluation|null $evaluation */
        $evaluation = $this->route('evaluation');

        return $evaluation !== null && $this->user()?->can('update', $evaluation);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array'],
            'items.*.score_value' => ['nullable', 'numeric'],
            'items.*.selected_option' => ['nullable', 'string', 'max:255'],
            'items.*.comment' => ['nullable', 'string', 'max:5000'],
            'items.*.audio_timestamp_start' => ['nullable', 'integer', 'min:0'],
            'items.*.audio_timestamp_end' => ['nullable', 'integer', 'min:0'],
            'general_notes' => ['nullable', 'string', 'max:10000'],
            'submit_evaluation' => ['sometimes', 'boolean'],
        ];
    }
}
