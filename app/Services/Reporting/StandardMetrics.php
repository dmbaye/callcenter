<?php

namespace App\Services\Reporting;

/**
 * Core telephony/reporting metrics. These definitions are standardized
 * and must not be redefined by tenants.
 */
final class StandardMetrics
{
    /** @var list<string> */
    public const CALL_STATUSES = [
        'answered',
        'missed',
        'abandoned',
        'failed',
        'voicemail',
        'system',
    ];

    /** @var list<string> */
    public const DIRECTIONS = ['inbound', 'outbound', 'internal'];

    /**
     * A call is "answered" when any leg in the interaction was answered by an agent.
     */
    public static function isAnswered(bool $anyAnsweredLeg): bool
    {
        return $anyAnsweredLeg;
    }

    /**
     * Service level = answered within target / eligible calls.
     * Eligibility rules are tenant-configurable (targets/short-abandon policy),
     * but the formula itself is not.
     */
    public static function serviceLevel(
        int $answeredWithinTarget,
        int $eligibleCalls,
    ): ?float {
        if ($eligibleCalls <= 0) {
            return null;
        }

        return round(($answeredWithinTarget / $eligibleCalls) * 100, 2);
    }

    /**
     * Abandonment rate = abandoned eligible calls / offered calls.
     */
    public static function abandonmentRate(
        int $abandonedCalls,
        int $offeredCalls,
    ): ?float {
        if ($offeredCalls <= 0) {
            return null;
        }

        return round(($abandonedCalls / $offeredCalls) * 100, 2);
    }

    /**
     * AHT = (talk + hold + after-call work) / handled calls.
     */
    public static function averageHandleTime(
        int $talkSeconds,
        int $holdSeconds,
        int $acwSeconds,
        int $handledCalls,
    ): ?int {
        if ($handledCalls <= 0) {
            return null;
        }

        return (int) round(($talkSeconds + $holdSeconds + $acwSeconds) / $handledCalls);
    }

    /**
     * Occupancy = handling time / (handling time + available idle time).
     */
    public static function occupancyRate(
        int $handlingSeconds,
        int $availableIdleSeconds,
    ): ?float {
        $denominator = $handlingSeconds + $availableIdleSeconds;

        if ($denominator <= 0) {
            return null;
        }

        return round(($handlingSeconds / $denominator) * 100, 2);
    }

    public static function answerRate(
        int $answered,
        int $total,
    ): ?float {
        if ($total <= 0) {
            return null;
        }

        return round(($answered / $total) * 100, 2);
    }
}
