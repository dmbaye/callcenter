<?php

namespace App\Http\Requests\Settings;

use App\Enums\RouteDestination;
use App\Models\InboundNumber;
use App\Services\Telephony\NumberPool;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InboundNumberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var InboundNumber|null $number */
        $number = $this->route('number');
        $poolNumber = $number?->fromPool() ? $number->number : null;
        $ignoreId = $number?->id;
        $pool = app(NumberPool::class);

        return [
            'number' => $poolNumber !== null
                ? ['nullable']
                : ['required', 'string', 'max:32', 'regex:/^\+?[0-9]{2,31}$/', Rule::unique('inbound_numbers', 'number')->ignore($ignoreId), function (string $attribute, mixed $value, \Closure $fail) use ($pool): void {
                    if ($pool->isPoolNumber((string) $value)) {
                        $fail(__('This number belongs to the platform pool and is assigned automatically.'));
                    }
                }],
            'label' => ['nullable', 'string', 'max:80'],
            'destination_type' => ['required', Rule::enum(RouteDestination::class)],
            'destination_target' => ['nullable'],
        ];
    }
}
