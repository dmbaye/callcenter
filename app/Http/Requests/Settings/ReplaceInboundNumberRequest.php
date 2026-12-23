<?php

namespace App\Http\Requests\Settings;

use App\Services\Telephony\NumberPool;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReplaceInboundNumberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $pool = app(NumberPool::class);

        return [
            'own_number' => [
                'required', 'string', 'max:32', 'regex:/^\+?[0-9]{2,31}$/',
                Rule::unique('inbound_numbers', 'number'),
                function (string $attribute, mixed $value, \Closure $fail) use ($pool): void {
                    if ($pool->isPoolNumber((string) $value)) {
                        $fail(__('This number belongs to the platform pool and is assigned automatically.'));
                    }
                },
            ],
        ];
    }

    public function ownNumber(): string
    {
        return (string) $this->validated('own_number');
    }
}
