<?php

namespace App\Http\Requests\Billing;

use App\Data\Plan;
use App\Enums\BillingCycle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BillingCheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'plan' => ['required', 'string', Rule::in(array_keys(Plan::all()))],
            'cycle' => ['required', Rule::enum(BillingCycle::class)],
            'extra_agents' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ];
    }
}
