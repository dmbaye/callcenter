<?php

namespace App\Console\Commands;

use App\Mail\ScheduledReportMail;
use App\Models\ReportSchedule;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class SendScheduledReports extends Command
{
    protected $signature = 'reports:send-scheduled';

    protected $description = 'Send scheduled saved reports by email';

    public function handle(): int
    {
        ReportSchedule::query()
            ->with(['team', 'savedReport'])
            ->where('active', true)
            ->chunkById(100, function ($schedules): void {
                foreach ($schedules as $schedule) {
                    if (! $schedule->team || ! $schedule->savedReport) {
                        continue;
                    }

                    if (! $this->isDue($schedule)) {
                        continue;
                    }

                    foreach ((array) ($schedule->recipients ?? []) as $email) {
                        if (is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                            Mail::to($email)
                                ->queue(new ScheduledReportMail(
                                    $schedule->team,
                                    $schedule->savedReport,
                                ));
                        }
                    }

                    $schedule->forceFill(['last_sent_at' => now()])->save();
                }
            });

        return self::SUCCESS;
    }

    private function isDue(ReportSchedule $schedule): bool
    {
        $last = $schedule->last_sent_at;

        if (! $last) {
            return true;
        }

        return match ($schedule->frequency) {
            'daily' => $last->lt(now()->startOfDay()),
            'weekly' => $last->lt(now()->startOfWeek()),
            'monthly' => $last->lt(now()->startOfMonth()),
            default => false,
        };
    }
}
