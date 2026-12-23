<?php

namespace App\Http\Requests\Workforce;

use Illuminate\Foundation\Http\FormRequest;

class StoreLeaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'leave_type_id' => ['required', 'integer'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'partial' => ['boolean'],
            'start_time' => ['nullable', 'required_if:partial,true', 'date_format:H:i'],
            'end_time' => ['nullable', 'required_if:partial,true', 'date_format:H:i'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $data = $this->validated();
        if (! $this->boolean('partial')) {
            $data['start_time'] = $data['end_time'] = null;
        }

        return $data;
    }
}
