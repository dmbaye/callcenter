<?php

namespace App\Http\Requests;

use App\Models\Team;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCallOutcomeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var Team|null $team */
        $team = $this->route('current_team');
        $values = $team ? array_values(array_map(fn (array $o) => $o['value'], $team->wrapUpOutcomes())) : [];

        return [
            'caller' => ['required', 'string', 'max:40'],
            'direction' => ['required', Rule::in(['inbound', 'outbound'])],
            'started_at' => ['required', 'date'],
            'ended_at' => ['nullable', 'date'],
            'duration' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'outcome' => ['required', 'string', Rule::in($values)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $data = $this->validated();
        $data['started_at'] = Carbon::parse($data['started_at'])->format('Y-m-d H:i:s');
        $data['ended_at'] = isset($data['ended_at'])
            ? Carbon::parse($data['ended_at'])->format('Y-m-d H:i:s')
            : null;

        return $data;
    }
}
