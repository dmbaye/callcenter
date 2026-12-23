<?php

use App\Models\Team;
use App\Services\Reporting\CallReportService;
use App\Services\Reporting\ReportingSettings;
use App\Services\Telephony\CallStats;

it('denies report access when role is not allowed by reporting settings', function () {
    $team = new Team;
    $team->reporting_settings = [
        'access' => [
            'view_reports' => ['owner', 'admin'],
            'export_reports' => ['owner'],
        ],
    ];

    expect(ReportingSettings::allows($team, 'agent', 'view_reports'))->toBeFalse();
    expect(ReportingSettings::allows($team, 'admin', 'view_reports'))->toBeTrue();
    expect(ReportingSettings::allows($team, 'admin', 'export_reports'))->toBeFalse();
    expect(ReportingSettings::allows($team, 'owner', 'export_reports'))->toBeTrue();
});

it('returns paginated call report shape', function () {
    $team = new Team;
    $team->id = 1;

    $this->mock(CallStats::class, function ($mock): void {
        $legs = collect([
            ['id' => '1', 'call_id' => 'c1', 'extension' => '1001', 'direction' => 'inbound', 'is_campaign' => false, 'name' => 'A', 'number' => '100', 'start' => now()->toDateTimeString(), 'answered' => true, 'billsec' => 60, 'duration' => 70, 'answer_seconds' => 5],
            ['id' => '2', 'call_id' => 'c2', 'extension' => '1001', 'direction' => 'outbound', 'is_campaign' => false, 'name' => 'B', 'number' => '200', 'start' => now()->subMinute()->toDateTimeString(), 'answered' => false, 'billsec' => 0, 'duration' => 20, 'answer_seconds' => null],
        ]);
        $mock->shouldReceive('legs')->andReturn($legs);
        $mock->shouldReceive('abandonedCallIds')->andReturn([]);
        $mock->shouldReceive('perAgentDetails')->andReturn([]);
    });

    $report = app(CallReportService::class)->overview($team, [
        'from' => now()->subDay()->toDateString(),
        'to' => now()->addDay()->toDateString(),
        'interval' => 'day',
        'direction' => 'all',
        'status' => 'all',
        'agent' => 'all',
        'page' => 1,
        'per_page' => 1,
    ], null);

    expect($report)->toHaveKeys(['summary', 'byInterval', 'byAgent', 'outcomes', 'calls'])
        ->and($report['calls'])->toHaveKeys(['data', 'total', 'per_page', 'current_page', 'last_page'])
        ->and($report['calls']['total'])->toBe(2)
        ->and($report['calls']['per_page'])->toBe(1)
        ->and($report['calls']['last_page'])->toBe(2)
        ->and(count($report['calls']['data']))->toBe(1);
});
