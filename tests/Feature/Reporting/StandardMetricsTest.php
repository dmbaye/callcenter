<?php

use App\Services\Reporting\StandardMetrics;

it('computes standard answer rate', function () {
    expect(StandardMetrics::answerRate(8, 10))->toBe(80.0);
    expect(StandardMetrics::answerRate(0, 0))->toBeNull();
});

it('computes standard service level', function () {
    expect(StandardMetrics::serviceLevel(8, 10))->toBe(80.0);
    expect(StandardMetrics::serviceLevel(1, 0))->toBeNull();
});

it('computes standard abandonment rate', function () {
    expect(StandardMetrics::abandonmentRate(2, 10))->toBe(20.0);
});

it('computes standard average handle time', function () {
    expect(StandardMetrics::averageHandleTime(300, 30, 60, 3))->toBe(130);
    expect(StandardMetrics::averageHandleTime(0, 0, 0, 0))->toBeNull();
});

it('computes standard occupancy rate', function () {
    expect(StandardMetrics::occupancyRate(3600, 600))->toBe(85.71);
});
