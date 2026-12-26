<?php

namespace App\Services\Reporting;

use App\Models\QueueEvent;
use App\Models\Team;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class QueueReportService
{
    /**
     * @param  array<string,mixed>  $filters
     * @return array{summary:array<string,mixed>,byQueue:list<array<string,mixed>>}
     */
    public function overview(
        Team $team,
        array $filters,
    ): array {
        [$from, $to] = $this->range($filters);
        $queueName = $this->queueName($filters);

        $events = QueueEvent::query()
            ->where('team_id', $team->id)
            ->whereBetween('occurred_at', [$from, $to])
            ->when($queueName, fn ($q) => $q->where('queue_name', $queueName))
            ->get([
                'queue_name',
                'call_id',
                'event',
                'data1',
                'data2',
                'data3',
                'occurred_at',
            ]);

        $byQueue = $events->groupBy(fn ($e) => (string) ($e->queue_name ?? ''))->map(function (Collection $group, string $name) use ($team) {
            return $this->queueMetrics($name, $group, $team);
        })->values()->all();

        $summary = $this->aggregateSummary($byQueue);

        return [
            'summary' => $summary,
            'byQueue' => $byQueue,
        ];
    }

    /**
     * @param  Collection<int,QueueEvent>  $events
     * @return array<string,mixed>
     */
    private function queueMetrics(
        string $queueName,
        Collection $events,
        Team $team,
    ): array {
        $entered = $events->where('event', 'ENTERQUEUE')->count();
        $connected = $events->where('event', 'CONNECT')->count();
        $abandoned = $events->where('event', 'ABANDON');
        $timeouts = $events->where('event', 'EXITWITHTIMEOUT')->count();

        $shortAbandonThreshold = ReportingSettings::shortAbandonSeconds($team);
        $slaTarget = ReportingSettings::serviceLevelTargetSeconds($team);
        $countAbandoned = ReportingSettings::countAbandonedInServiceLevel($team);

        $abandonedCount = $abandoned->count();
        $shortAbandons = $abandoned->filter(fn ($e) => $this->waitSeconds($e) !== null && $this->waitSeconds($e) < $shortAbandonThreshold)->count();

        $waits = $events->whereIn('event', ['CONNECT', 'ABANDON', 'EXITWITHTIMEOUT'])
            ->map(fn ($e) => $this->waitSeconds($e))
            ->filter(fn ($v) => $v !== null)
            ->values();

        $talks = $events->whereIn('event', ['COMPLETEAGENT', 'COMPLETECALLER'])
            ->map(fn ($e) => $this->talkSeconds($e))
            ->filter(fn ($v) => $v !== null)
            ->values();

        $answeredWithinTarget = $events->where('event', 'CONNECT')
            ->filter(fn ($e) => ($this->waitSeconds($e) ?? PHP_INT_MAX) <= $slaTarget)
            ->count();

        $eligible = $countAbandoned ? ($connected + $abandonedCount) : $connected;

        return [
            'queue' => $queueName,
            'entered' => $entered,
            'connected' => $connected,
            'abandoned' => $abandonedCount,
            'short_abandons' => $shortAbandons,
            'timeouts' => $timeouts,
            'avg_wait_seconds' => $waits->isEmpty() ? null : (int) round((float) $waits->avg()),
            'max_wait_seconds' => $waits->isEmpty() ? null : (int) $waits->max(),
            'avg_talk_seconds' => $talks->isEmpty() ? null : (int) round((float) $talks->avg()),
            'service_level' => StandardMetrics::serviceLevel($answeredWithinTarget, $eligible),
            'abandonment_rate' => StandardMetrics::abandonmentRate($abandonedCount, $entered > 0 ? $entered : ($connected + $abandonedCount + $timeouts)),
        ];
    }

    /**
     * @param  list<array<string,mixed>>  $byQueue
     * @return array<string,mixed>
     */
    private function aggregateSummary(array $byQueue): array
    {
        $entered = array_sum(array_column($byQueue, 'entered'));
        $connected = array_sum(array_column($byQueue, 'connected'));
        $abandoned = array_sum(array_column($byQueue, 'abandoned'));
        $timeouts = array_sum(array_column($byQueue, 'timeouts'));

        return [
            'entered' => $entered,
            'connected' => $connected,
            'abandoned' => $abandoned,
            'timeouts' => $timeouts,
            'answer_rate' => $entered > 0
                ? round(($connected / $entered) * 100, 2)
                : null,
            'abandonment_rate' => $entered > 0
                ? round(($abandoned / $entered) * 100, 2)
                : null,
        ];
    }

    private function waitSeconds(QueueEvent $event): ?int
    {
        // Common Asterisk queue_log layouts.
        return match ($event->event) {
            'CONNECT', 'COMPLETEAGENT', 'COMPLETECALLER' => $this->int($event->data1),
            'ABANDON', 'EXITWITHTIMEOUT' => $this->int($event->data3),
            default => $this->int($event->data1),
        };
    }

    private function talkSeconds(QueueEvent $event): ?int
    {
        return match ($event->event) {
            'COMPLETEAGENT', 'COMPLETECALLER' => $this->int($event->data2),
            default => null,
        };
    }

    private function int(mixed $value): ?int
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        return max(0, (int) $value);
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

    /**
     * @param  array<string,mixed>  $filters
     */
    private function queueName(array $filters): ?string
    {
        $queue = $filters['queue'] ?? null;

        return is_string($queue) && $queue !== '' && $queue !== 'all'
            ? $queue
            : null;
    }
}
