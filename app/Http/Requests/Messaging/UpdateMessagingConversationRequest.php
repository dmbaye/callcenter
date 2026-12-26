<?php

namespace App\Http\Requests\Messaging;

use App\Enums\MessagingConversationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMessagingConversationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(MessagingConversationStatus::class)],
            'assigned_to_user_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'crm_record_id' => ['sometimes', 'nullable', 'integer', 'exists:crm_records,id'],
            'outcome' => ['sometimes', 'nullable', 'string', 'max:60', 'required_if:status,closed'],
            'outcome_note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
