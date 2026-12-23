<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CallHistoryFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'in:ANSWERED,NO ANSWER,BUSY,FAILED,CONGESTION,SYSTEM'],
            'direction' => ['nullable', 'in:incoming,outgoing,internal'],
            'hours' => ['nullable', 'in:open,off'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'agent' => ['nullable', 'string', 'max:20'],
            'per_page' => ['nullable', 'integer', 'in:10,15,25,50'],
            'format' => ['nullable', 'in:csv,xlsx'],
        ];
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        return $this->validated();
    }
}
