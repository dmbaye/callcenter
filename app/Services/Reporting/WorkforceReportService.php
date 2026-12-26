<?php

namespace App\Services\Reporting;

use App\Enums\TeamPermission;
use App\Models\ShiftAssignment;
use App\Models\Team;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\TeamAgents;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class WorkforceReportService
{
    public function __construct(
        private TeamAgents $teamAgents,
    ) {}

    /**
     * @param  array<string,mixed>  $filters
     * @return array{summary:array<string,mixed>,agents:list<array<string,mixed>>}
     */
    public function overview(
        Team $team,
        array $filters,
        ?User $viewer = null,
    ): array {
        [$from, $to] = $this->range($filters);
        $canViewTeam = $viewer?->hasTeamPermission($team, TeamPermission::MonitorAgents)
            ?? false;
        $requested = is_string($filters['agent'] ?? null)
            ? $filters['agent']
            : null;

        $agents = $this->teamAgents->for($team)->map(fn (User $m) => ['id' => $m->id, 'name' => $m->name])->values();
        if (! $canViewTeam) {
            $agents = $agents->where('id', $viewer?->id)->values();
        } elseif ($requested && $requested !== 'all') {
            $agents = $agents->where('id', (int) $requested)->values();
        }

        $userIds = $agents->pluck('id')->all();

        $assignments = ShiftAssignment::query()
            ->where('team_id', $team->id)
            ->whereIn('user_id', $userIds ?: [0])
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->get();

        $entries = TimeEntry::query()
            ->with('breaks')
            ->where('team_id', $team->id)
            ->whereIn('user_id', $userIds ?: [0])
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->get();

        $rows = $agents->map(function (array $agent) use ($assignments, $entries) {
            $a = $assignments->where('user_id', $agent['id']);
            $e = $entries->where('user_id', $agent['id']);

            $scheduledMinutes = (int) $a->sum(fn (ShiftAssignment $s) => $s->scheduledMinutes());
            $workedMinutes = (int) $e->sum(fn (TimeEntry $t) => $t->workedMinutes());
            $breakMinutes = (int) $e->sum(fn (TimeEntry $t) => $t->breakMinutes());
            $late = $this->lateCount($a, $e);
            $early = $this->earlyDepartureCount($a, $e);
            $absences = $this->absenceCount($a, $e);

            $adherence = $scheduledMinutes > 0 ? round(min(100, ($workedMinutes / $scheduledMinutes) * 100), 2) : null;

            return [
                'id' => $agent['id'],
                'name' => $agent['name'],
                'scheduled_minutes' => $scheduledMinutes,
                'worked_minutes' => $workedMinutes,
                'break_minutes' => $breakMinutes,
                'late_count' => $late,
                'early_departure_count' => $early,
                'absence_count' => $absences,
                'adherence' => $adherence,
            ];
        })->values()->all();

        $summary = [
            'agents' => count($rows),
            'scheduled_minutes' => (int) collect($rows)->sum('scheduled_minutes'),
            'worked_minutes' => (int) collect($rows)->sum('worked_minutes'),
            'late_count' => (int) collect($rows)->sum('late_count'),
            'absence_count' => (int) collect($rows)->sum('absence_count'),
        ];

        return ['summary' => $summary, 'agents' => $rows];
    }

    private function lateCount(
        Collection $assignments,
        Collection $entries,
    ): int {
        $late = 0;
        foreach ($assignments as $assignment) {
            $entry = $entries->firstWhere('shift_assignment_id', $assignment->id)
                ?? $entries->first(fn (TimeEntry $e) => $e->date?->toDateString() === $assignment->date?->toDateString());
            if ($entry && $entry->clock_in_at && $entry->clock_in_at->gt($assignment->starts_at->addMinutes(5))) {
                $late++;
            }
        }

        return $late;
    }

    private function earlyDepartureCount(
        Collection $assignments,
        Collection $entries,
    ): int {
        $count = 0;
        foreach ($assignments as $assignment) {
            $entry = $entries->firstWhere('shift_assignment_id', $assignment->id);
            if ($entry && $entry->clock_out_at && $entry->clock_out_at->lt($assignment->ends_at->subMinutes(5))) {
                $count++;
            }
        }

        return $count;
    }

    private function absenceCount(
        Collection $assignments,
        Collection $entries,
    ): int {
        $count = 0;
        foreach ($assignments as $assignment) {
            $hasEntry = $entries->contains(fn (TimeEntry $e) => $e->shift_assignment_id === $assignment->id
                || $e->date?->toDateString() === $assignment->date?->toDateString());
            if (! $hasEntry && $assignment->starts_at->lt(now())) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @param  array<string,mixed>  $filters
     * @return array{0:Carbon,1:Carbon}
     */
    private function range(array $filters): array
    {
        $to = ! empty($filters['to'])
            ? Carbon::parse((string) $filters['to'])->endOfDay()
            : now();
        $from = ! empty($filters['from'])
            ? Carbon::parse((string) $filters['from'])->startOfDay()
            : $to->copy()->subDays(6)->startOfDay();
        if ($from->gt($to)) {
            [$from, $to] = [
                $to->copy()->startOfDay(),
                $from->copy()->endOfDay(),
            ];
        }

        return [$from, $to];
    }
}
