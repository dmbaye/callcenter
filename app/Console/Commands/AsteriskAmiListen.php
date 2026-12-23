<?php

namespace App\Console\Commands;

use App\Services\Asterisk\AsteriskAmiListener;
use App\Services\Campaigns\CampaignCallEvents;
use App\Services\MonitoringNotifier;
use App\Services\Telephony\InboundCallEvents;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class AsteriskAmiListen extends Command
{
    protected $signature = 'asterisk:ami-listen
                            {--interval=2 : Seconds between live AMI snapshot refreshes}
                            {--socket= : Override the Unix socket path}';

    protected $description = 'Run the long-lived Asterisk AMI listener daemon';

    public function handle(
        AsteriskAmiListener $listener,
        MonitoringNotifier $notifier,
        CampaignCallEvents $campaignEvents,
        InboundCallEvents $inboundEvents,
    ): int {
        $log = function (string $message): void {
            $this->line($message);
            Log::channel('ami')->info($message);
        };

        $listener->run(
            max(1, (int) $this->option('interval')),
            $this->option('socket') ?: null,
            $log,
            fn (array $keys) => $notifier->notifyKeys($keys),
            function (array $event) use ($campaignEvents, $inboundEvents): void {
                Log::channel('ami')->debug('AMI event', [
                    'event' => $event['Event'] ?? null,
                    'user_event' => $event['UserEvent'] ?? null,
                ]);
                $campaignEvents->handle($event);
                $inboundEvents->handle($event);
            },
        );

        return self::SUCCESS;
    }
}
