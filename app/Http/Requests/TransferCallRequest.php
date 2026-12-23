<?php

namespace App\Http\Requests;

use App\Services\Asterisk\AsteriskQueues;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransferCallRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $team = $this->route('current_team');
        $queues = app(AsteriskQueues::class);

        return [
            'queue' => ['required', 'string', 'max:80', Rule::in($queues->names($team))],
        ];
    }
}
