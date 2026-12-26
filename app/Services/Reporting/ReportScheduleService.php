<?php

namespace App\Services\Reporting;

use App\Models\ReportSchedule;
use App\Models\SavedReport;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Collection;

class ReportScheduleService
{
    public function list(Team $team): Collection
    {
        return ReportSchedule::query()
            ->where('team_id', $team->id)
            ->with('savedReport:id,name,report_type')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ReportSchedule $s) => [
                'id' => $s->id,
                'saved_report_id' => $s->saved_report_id,
                'report_name' => $s->savedReport?->name,
                'report_type' => $s->savedReport?->report_type,
                'recipients' => $s->recipients ?? [],
                'frequency' => $s->frequency,
                'format' => $s->format,
                'active' => (bool) $s->active,
                'last_sent_at' => $s->last_sent_at?->toDateTimeString(),
            ])->values();
    }

    public function savedReports(
        Team $team,
        User $user,
    ): Collection {
        return SavedReport::query()
            ->where('team_id', $team->id)
            ->where(fn ($q) => $q->where('is_shared', true)->orWhere('user_id', $user->id))
            ->orderBy('name')
            ->get(['id', 'name', 'report_type']);
    }

    /**
     * @param  list<string>  $recipients
     */
    public function create(
        Team $team,
        User $user,
        array $data,
        array $recipients,
    ): ReportSchedule {
        $report = SavedReport::query()
            ->where('team_id', $team->id)
            ->findOrFail($data['saved_report_id']);

        return ReportSchedule::query()->create([
            'team_id' => $team->id,
            'saved_report_id' => $report->id,
            'created_by' => $user->id,
            'recipients' => $recipients,
            'frequency' => $data['frequency'],
            'format' => $data['format'],
            'active' => (bool) ($data['active'] ?? true),
        ]);
    }

    /**
     * @param  list<string>  $recipients
     */
    public function update(
        ReportSchedule $schedule,
        array $data,
        array $recipients,
    ): void {
        $schedule->update([
            'recipients' => $recipients,
            'frequency' => $data['frequency'],
            'active' => (bool) ($data['active'] ?? false),
        ]);
    }
}
