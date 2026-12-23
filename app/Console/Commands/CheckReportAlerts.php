<?php

namespace App\Console\Commands;

use App\Models\Team;
use App\Models\User;
use App\Notifications\ReportThresholdAlert;
use App\Services\Reporting\CallReportService;
use App\Services\Reporting\QueueReportService;
use App\Services\Reporting\ReportingSettings;
use Illuminate\Console\Command;

class CheckReportAlerts extends Command
{
    protected $signature = 'reports:check-alerts {--team= : Team ID}';

    protected $description = 'Evaluate reporting thresholds and notify team admins when exceeded';

    public function handle(CallReportService $calls, QueueReportService $queues): int
    {
        $query = Team::query()->whereNotNull('asterisk_key');
        if ($teamId = $this->option('team')) {
            $query->where('id', (int) $teamId);
        }

        $query->chunkById(100, function ($teams) use ($calls, $queues): void {
            foreach ($teams as $team) {
                $this->checkTeam($team, $calls, $queues);
            }
        });

        return self::SUCCESS;
    }

    private function checkTeam(
        Team $team,
        CallReportService $calls,
        QueueReportService $queues,
    ): void {
        $alerts = ReportingSettings::alerts($team);
        $filters = ['from' => now()->toDateString(), 'to' => now()->toDateString(), 'interval' => 'day', 'direction' => 'all', 'status' => 'all', 'agent' => 'all'];

        $callReport = $calls->overview($team, $filters, null);
        $queueReport = $queues->overview($team, ['from' => $filters['from'], 'to' => $filters['to'], 'queue' => 'all']);

        $messages = [];
        $maxAbandon = $alerts['abandonment_rate_max'] ?? null;
        if (is_numeric($maxAbandon) && ($queueReport['summary']['abandonment_rate'] ?? null) !== null && $queueReport['summary']['abandonment_rate'] > (float) $maxAbandon) {
            $messages[] = "Abandonment rate {$queueReport['summary']['abandonment_rate']}% exceeds {$maxAbandon}%.";
        }

        $minSla = $alerts['service_level_min'] ?? null;
        $sla = collect($queueReport['byQueue'] ?? [])->avg('service_level');
        if (is_numeric($minSla) && $sla !== null && $sla < (float) $minSla) {
            $messages[] = 'Service level '.round((float) $sla, 2)."% is below {$minSla}%.";
        }

        $maxMissed = $alerts['missed_calls_max'] ?? null;
        if (is_numeric($maxMissed) && ($callReport['summary']['missed'] ?? 0) > (int) $maxMissed) {
            $messages[] = "Missed calls {$callReport['summary']['missed']} exceed {$maxMissed}.";
        }

        if ($messages === []) {
            return;
        }

        $recipients = $team->allUsers()->filter(fn (User $u) => in_array($u->teamRole($team)?->value, ReportingSettings::accessRoles($team, 'view_reports'), true));

        foreach ($recipients as $user) {
            $user->notify(new ReportThresholdAlert($team, $messages));
        }
    }
}
