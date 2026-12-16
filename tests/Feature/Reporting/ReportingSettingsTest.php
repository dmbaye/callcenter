<?php

use App\Models\Team;
use App\Services\Reporting\ReportingSettings;

it('uses default reporting access roles', function () {
    $team = new Team;
    $team->reporting_settings = null;

    expect(ReportingSettings::allows($team, 'admin', 'view_reports'))->toBeTrue();
    expect(ReportingSettings::allows($team, 'agent', 'view_costs'))->toBeFalse();
    expect(ReportingSettings::serviceLevelTargetSeconds($team))->toBe(20);
});

it('allows tenant reporting settings overrides for targets but keeps role checks', function () {
    $team = new Team;
    $team->reporting_settings = [
        'service_level' => ['target_seconds' => 30, 'short_abandon_seconds' => 7, 'count_abandoned' => true],
        'access' => ['view_costs' => ['owner']],
    ];

    expect(ReportingSettings::serviceLevelTargetSeconds($team))->toBe(30);
    expect(ReportingSettings::shortAbandonSeconds($team))->toBe(7);
    expect(ReportingSettings::countAbandonedInServiceLevel($team))->toBeTrue();
    expect(ReportingSettings::allows($team, 'admin', 'view_costs'))->toBeFalse();
    expect(ReportingSettings::allows($team, 'owner', 'view_costs'))->toBeTrue();
});
