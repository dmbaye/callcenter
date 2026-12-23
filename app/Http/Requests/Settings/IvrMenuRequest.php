<?php

namespace App\Http\Requests\Settings;

use App\Enums\RouteDestination;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IvrMenuRequest extends FormRequest
{
    private const SOUND = ['string', 'max:120', 'regex:/^[A-Za-z0-9_\/.-]+$/'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'greeting_sound' => ['required', ...self::SOUND],
            'invalid_sound' => ['nullable', ...self::SOUND],
            'timeout' => ['required', 'integer', 'min:1', 'max:30'],
            'max_retries' => ['required', 'integer', 'min:1', 'max:5'],
            'options' => ['array', 'max:11'],
            'options.*.digit' => ['required', 'string', 'regex:/^[0-9*]$/', 'distinct'],
            'options.*.label' => ['nullable', 'string', 'max:40'],
            'options.*.type' => ['required', Rule::enum(RouteDestination::class)],
            'options.*.target' => ['nullable'],
            'fallback_type' => ['required', Rule::enum(RouteDestination::class)],
            'fallback_target' => ['nullable'],
        ];
    }
}
