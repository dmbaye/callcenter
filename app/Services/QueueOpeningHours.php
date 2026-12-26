<?php

namespace App\Services;

use App\Models\CallQueue;
use App\Models\QueueHour;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Turns a queue's queue_hours rows into GotoIfTime() groups.
 */
class QueueOpeningHours
{
    /**
     * @return array{open: bool, reason: 'open'|'emergency'|'holiday'|'closed'}
     */
    public function status(CallQueue $queue, ?CarbonInterface $at = null): array
    {
        $at ??= Carbon::now();

        if ($queue->emergency_closed) {
            return ['open' => false, 'reason' => 'emergency'];
        }

        $closures = $queue->relationLoaded('closures')
            ? $queue->closures
            : $queue->closures()->get();

        $date = $at->toDateString();
        $isHoliday = $closures->contains(fn ($closure) => $closure->date?->toDateString() === $date);
        if ($isHoliday) {
            return ['open' => false, 'reason' => 'holiday'];
        }

        $hours = $queue->relationLoaded('hours')
            ? $queue->hours
            : $queue->hours()->orderBy('weekday')->get();

        if ($hours->isEmpty()) {
            return ['open' => true, 'reason' => 'open'];
        }

        $weekday = $at->dayOfWeekIso - 1; // 0=Monday ... 6=Sunday
        $time = $at->format('H:i:s');

        $open = $hours->contains(function (QueueHour $row) use ($weekday, $time) {
            if ((int) $row->weekday !== $weekday) {
                return false;
            }

            $opens = (string) $row->opens_at;
            $closes = (string) $row->closes_at;

            return $time >= $opens && $time < $closes;
        });

        return ['open' => $open, 'reason' => $open ? 'open' : 'closed'];
    }

    /**
     * Days sharing the same time range are grouped, e.g.
     * [['times' => '08:00-18:00', 'days' => 'mon&tue&wed&thu&fri'], ...].
     *
     * @return list<array{times: string, days: string}>
     */
    public function timeGroups(CallQueue $queue): array
    {
        $groups = [];

        $rows = $queue->relationLoaded('hours')
            ? $queue->hours->sortBy('weekday')
            : $queue->hours()->orderBy('weekday')->get();

        foreach ($rows as $row) {
            $times = $this->range((string) $row->opens_at, (string) $row->closes_at);

            $groups[$times]['times'] ??= $times;
            $groups[$times]['days'][] = QueueHour::DAY_NAMES[$row->weekday];
        }

        return array_map(
            // « & » separates list items: « | » is a field separator for GotoIfTime,
            // so « mon|tue » never matched and the queue always played closed.
            fn (array $group): array => ['times' => $group['times'], 'days' => implode('&', $group['days'])],
            array_values($groups),
        );
    }

    private function range(string $opensAt, string $closesAt): string
    {
        $opens = substr($opensAt, 0, 5);
        $closes = substr($closesAt, 0, 5);

        if ($closes <= $opens) {
            throw new RuntimeException("Invalid opening hours: closes_at [{$closes}] must be after opens_at [{$opens}].");
        }

        return "{$opens}-{$closes}";
    }
}
