<?php

namespace App\Http\Requests\Messaging;

use App\Enums\MessagingChannelType;
use App\Enums\MessagingProvider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMessagingChannelRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:120'],
            'provider' => ['required', Rule::enum(MessagingProvider::class)],
            'type' => ['required', Rule::enum(MessagingChannelType::class)],
            'external_id' => ['required', 'string', 'max:190'],
            'access_token' => ['nullable', 'string', 'max:4000'],
            'webhook_secret' => ['nullable', 'string', 'max:255'],
        ];
    }
}
