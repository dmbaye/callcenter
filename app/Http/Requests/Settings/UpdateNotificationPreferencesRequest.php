<?php

namespace App\Http\Requests\Settings;

use App\Support\NotificationPreferences;
use Illuminate\Foundation\Http\FormRequest;

class UpdateNotificationPreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = ['preferences' => ['required', 'array']];

        foreach (array_keys(NotificationPreferences::categories()) as $key) {
            $rules["preferences.{$key}.".NotificationPreferences::IN_APP] = ['sometimes', 'boolean'];
            $rules["preferences.{$key}.".NotificationPreferences::EMAIL] = ['sometimes', 'boolean'];
        }

        return $rules;
    }

    /**
     * @return array<string, array<string, bool>>
     */
    public function preferences(): array
    {
        return (array) $this->validated('preferences');
    }
}
