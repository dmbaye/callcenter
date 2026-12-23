<?php

namespace App\Http\Requests\Workforce;

use Illuminate\Foundation\Http\FormRequest;

class ReviewDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'approve' => ['required', 'boolean'],
            'review_note' => [$this->boolean('approve') ? 'nullable' : 'required', 'string', 'max:500'],
        ];
    }

    public function approved(): bool
    {
        return (bool) $this->validated('approve');
    }

    public function note(): ?string
    {
        return $this->validated('review_note');
    }
}
