<?php

namespace App\Services\Reporting;

use App\Models\CallOutcome;
use App\Models\CallSession;
use App\Models\CallSurvey;
use App\Models\CampaignAttempt;
use App\Models\Team;
use App\Services\Telephony\CallStats;
use App\Services\Telephony\OutboundUsage;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class AdvancedReportService
{
    public function __construct(
        private CallStats $callStats,
        private OutboundUsage $outboundUsage,
    ) {}

    /**
     * @param  array<string,mixed>  $filters
     * @return array<string,mixed>
     */
    public function overview(
        Team $team,
        array $filters,
    ): array {
        [$from, $to] = $this->range($filters);
        $calls = $this->calls($team, $from, $to);

        return [
            'fcr' => $this->firstCallResolution($calls),
            'repeatContacts' => $this->repeatContacts($calls),
            'callbackEffectiveness' => $this->callbackEffectiveness($team, $from, $to),
            'costs' => $this->costs($team, $from, $to),
            'csat' => $this->csat($team, $from, $to),
            'funnel' => $this->funnel($team, $from, $to, $calls),
            'forecast' => $this->forecast($calls),
        ];
    }

    /** @return Collection<int,array<string,mixed>> */
    private function calls(
        Team $team,
        Carbon $from,
        Carbon $to,
    ): Collection {
        try {
            if (Schema::hasTable('call_sessions') && CallSession::query()->where('team_id', $team->id)->whereBetween('started_at', [$from, $to])->exists()) {
                return CallSession::query()->where('team_id', $team->id)->whereBetween('started_at', [$from, $to])->get()->map(fn (CallSession $s) => [
                    'number' => (string) ($s->caller ?? ''),
                    'direction' => (string) $s->direction,
                    'answered' => (bool) $s->is_answered,
                    'started_at' => optional($s->started_at)->toDateTimeString(),
                    'outcome' => $s->outcome,
                ]);
            }
        } catch (\Throwable) {
        }

        $legs = $this->callStats->legs($team, $from, $to);

        return $legs->groupBy('call_id')->map(fn (Collection $group) => [
            'number' => (string) ($group->first()['number'] ?? ''),
            'direction' => (string) ($group->first()['direction'] ?? 'inbound'),
            'answered' => $group->contains('answered', true),
            'started_at' => (string) ($group->first()['start'] ?? ''),
            'outcome' => null,
        ])->values();
    }

    /** @param Collection<int,array<string,mixed>> $calls */
    private function firstCallResolution(Collection $calls): array
    {
        $resolvedOutcomes = ['resolved', 'success'];
        $byNumber = $calls->where('direction', 'inbound')->where('number', '!=', '')->groupBy('number');
        $total = $byNumber->count();
        $fcr = 0;
        foreach ($byNumber as $numberCalls) {
            $sorted = $numberCalls->sortBy('started_at')->values();
            $first = $sorted->first();
            if ($first && $sorted->count() === 1 && in_array($first['outcome'], $resolvedOutcomes, true)) {
                $fcr++;
            }
        }

        return [
            'eligible' => $total,
            'resolved_first_contact' => $fcr,
            'rate' => $total > 0
                ? round(($fcr / $total) * 100, 2)
                : null,
        ];
    }

    /** @param Collection<int,array<string,mixed>> $calls */
    private function repeatContacts(Collection $calls): array
    {
        $byNumber = $calls
            ->where('direction', 'inbound')
            ->where('number', '!=', '')
            ->groupBy('number');
        $repeat = $byNumber->filter(fn (Collection $g) => $g->count() > 1);

        return [
            'unique_callers' => $byNumber->count(),
            'repeat_callers' => $repeat->count(),
            'repeat_rate' => $byNumber->count() > 0
                ? round(($repeat->count() / $byNumber->count()) * 100, 2)
                : null,
            'top_repeat' => $repeat->map(fn (Collection $g, $number) => ['number' => (string) $number, 'calls' => $g->count()])->sortByDesc('calls')->take(10)->values()->all(),
        ];
    }

    private function callbackEffectiveness(
        Team $team,
        Carbon $from,
        Carbon $to,
    ): array {
        $callbacks = CallOutcome::query()
            ->where('team_id', $team->id)
            ->where('outcome', 'callback')
            ->whereBetween('started_at', [$from, $to])
            ->count();
        $callbackAttempts = CampaignAttempt::query()
            ->where('team_id', $team->id)
            ->whereBetween('created_at', [$from, $to])
            ->whereNotNull('dispositioned_at')
            ->get();

        // Approximation: callbacks logged as outcome.
        $successful = CallOutcome::query()
            ->where('team_id', $team->id)
            ->where('outcome', 'resolved')
            ->whereBetween('started_at', [$from, $to])
            ->count();

        return [
            'callbacks_scheduled' => $callbacks,
            'resolved_after_callbacks_period' => $successful,
            'rate' => $callbacks > 0
                ? round(($successful / $callbacks) * 100, 2)
                : null,
        ];
    }

    private function costs(
        Team $team,
        Carbon $from,
        Carbon $to,
    ): array {
        try {
            return $this->outboundUsage->summary($team, $from, $to);
        } catch (\Throwable) {
            return [
                'available' => false,
                'message' => 'Outbound usage data unavailable.',
            ];
        }
    }

    private function csat(
        Team $team,
        Carbon $from,
        Carbon $to,
    ): array {
        try {
            if (! Schema::hasTable('call_surveys')) {
                return ['available' => false];
            }
            $surveys = CallSurvey::query()
                ->where('team_id', $team->id)
                ->whereBetween('created_at', [$from, $to])
                ->get();
            $avg = $surveys->avg('score');

            return [
                'count' => $surveys->count(),
                'average_score' => $avg !== null ? round((float) $avg, 2) : null,
            ];
        } catch (\Throwable) {
            return ['available' => false];
        }
    }

    /** @param Collection<int,array<string,mixed>> $calls */
    private function funnel(
        Team $team,
        Carbon $from,
        Carbon $to,
        Collection $calls,
    ): array {
        $totalCalls = $calls->count();
        $answered = $calls->where('answered', true)->count();
        $qualified = CallOutcome::query()
            ->where('team_id', $team->id)
            ->whereBetween('started_at', [$from, $to])
            ->whereIn('outcome', ['resolved', 'callback'])
            ->count();
        $conversions = CallOutcome::query()
            ->where('team_id', $team->id)
            ->whereBetween('started_at', [$from, $to])
            ->where('outcome', 'resolved')
            ->count();

        return [
            'calls' => $totalCalls,
            'answered' => $answered,
            'qualified' => $qualified,
            'conversions' => $conversions,
        ];
    }

    /** @param Collection<int,array<string,mixed>> $calls */
    private function forecast(Collection $calls): array
    {
        $byHour = $calls->groupBy(function ($c) {
            return $c['started_at']
                ? Carbon::parse($c['started_at'])->format('H:00')
                : '00:00';
        })->map(fn (Collection $g, $hour) => [
            'hour' => $hour,
            'avg' => round($g->count() / max(1, $g->groupBy(fn ($x) => substr((string) $x['started_at'], 0, 10))->count()), 2),
        ])
            ->sortBy('hour')
            ->values()
            ->all();

        return [
            'by_hour' => $byHour,
            'note' => 'Simple average based on selected period.',
        ];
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
            : $to->copy()->subDays(29)->startOfDay();
        if ($from->gt($to)) {
            [$from, $to] = [
                $to->copy()->startOfDay(),
                $from->copy()->endOfDay(),
            ];
        }

        return [$from, $to];
    }
}
