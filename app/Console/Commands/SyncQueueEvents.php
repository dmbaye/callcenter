<?php

namespace App\Console\Commands;

use App\Models\Team;
use App\Services\Reporting\QueueEventSync;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SyncQueueEvents extends Command
{
    protected $signature = 'reports:sync-queue-events
        {--from= : Start date (Y-m-d), default 7 days ago}
        {--to= : End date (Y-m-d), default today}
        {--team= : Team ID to sync (optional)}';

    protected $description = 'Sync Asterisk queue_log into normalized queue_events reporting table';

    public function handle(QueueEventSync $sync): int
    {
        $from = $this->option('from')
            ? Carbon::parse((string) $this->option('from'))->startOfDay()
            : now()->subDays(7)->startOfDay();
        $to = $this->option('to')
            ? Carbon::parse((string) $this->option('to'))->endOfDay()
            : now()->endOfDay();

        $teamId = $this->option('team');
        if ($teamId) {
            $team = Team::query()->findOrFail((int) $teamId);
            $count = $sync->syncTeam($team, $from, $to);
            $this->info("Synced {$count} queue events for team {$team->id}.");

            return self::SUCCESS;
        }

        $result = $sync->syncAll($from, $to);
        $this->info("Synced {$result['events']} queue events across {$result['teams']} team(s).");

        return self::SUCCESS;
    }
}
