<?php

namespace App\Console\Commands;

use App\Models\Team;
use App\Services\Reporting\CallSessionSync;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SyncCallSessions extends Command
{
    protected $signature = 'reports:sync-call-sessions
        {--from= : Start date (Y-m-d), default 7 days ago}
        {--to= : End date (Y-m-d), default today}
        {--team= : Team ID to sync (optional)}';

    protected $description = 'Sync Asterisk CDR calls into normalized call_sessions reporting table';

    public function handle(CallSessionSync $sync): int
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
            $this->info("Synced {$count} call sessions for team {$team->id}.");

            return self::SUCCESS;
        }

        $result = $sync->syncAll($from, $to);
        $this->info("Synced {$result['sessions']} call sessions across {$result['teams']} team(s).");

        return self::SUCCESS;
    }
}
