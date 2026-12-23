<?php

namespace App\Http\Requests;

use App\Models\Team;
use App\Services\PlanLimits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MeetingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var Team $team */
        $team = $this->route('current_team');
        $name = (string) $this->route()?->getName();
        $scheduledOnly = str_contains($name, 'schedule') || str_ends_with($name, '.update');
        $scheduled = $scheduledOnly || $this->input('mode') === 'scheduled';
        $limits = app(PlanLimits::class);
        $limit = $limits->limits($team)['meeting_minutes'];
        $durations = array_values(array_filter(
            array_map('intval', (array) config('meetings.durations')),
            fn (int $minutes) => $limit === null || $minutes <= $limit,
        ));

        return [
            'mode' => ['nullable', Rule::in(['instant', 'scheduled'])],
            'title' => [$scheduled ? 'required' : 'nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'scheduled_at' => [$scheduled ? 'required' : 'nullable', 'date', 'after:'.now()->subMinutes(5)->toIso8601String()],
            'duration_minutes' => [$scheduled ? 'required' : 'nullable', 'integer', Rule::in($durations)],
            'invitees' => ['array', 'max:100'],
            'invitees.*' => ['integer', Rule::exists('team_members', 'user_id')->where('team_id', $team->id)],
        ];
    }

    public function messages(): array
    {
        /** @var Team $team */
        $team = $this->route('current_team');
        $limits = app(PlanLimits::class);

        return [
            'scheduled_at.after' => __('Choose a date and time in the future.'),
            'duration_minutes.in' => __('Your :plan plan allows meetings of up to :minutes minutes.', [
                'plan' => $team->plan()->name,
                'minutes' => $limits->limits($team)['meeting_minutes'],
            ]),
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => __('title'),
            'scheduled_at' => __('date and time'),
            'duration_minutes' => __('duration'),
        ];
    }
}
