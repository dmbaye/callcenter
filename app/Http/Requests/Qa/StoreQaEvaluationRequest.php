<?php

namespace App\Http\Requests\Qa;

use App\Models\QaEvaluation;
use Illuminate\Foundation\Http\FormRequest;

class StoreQaEvaluationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $team = $this->route('current_team');

        return $team && $this->user()?->can('create', [QaEvaluation::class, $team]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'call_recording_id' => ['required', 'integer', 'exists:call_recordings,id'],
            'scorecard_id' => ['required', 'uuid', 'exists:qa_scorecards,id'],
            'agent_id' => ['required', 'integer', 'exists:users,id'],
        ];
    }
}
