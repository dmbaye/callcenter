<?php

namespace App\Http\Requests\Qa;

use App\Models\QaEvaluation;
use Illuminate\Foundation\Http\FormRequest;

class DisputeQaEvaluationRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var QaEvaluation|null $evaluation */
        $evaluation = $this->route('evaluation');

        return $evaluation !== null && $this->user()?->can('dispute', $evaluation);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'dispute_reason' => ['required', 'string', 'max:5000'],
        ];
    }
}
