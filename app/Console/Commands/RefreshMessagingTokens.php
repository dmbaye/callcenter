<?php

namespace App\Console\Commands;

use App\Enums\MessagingProvider;
use App\Models\MessagingChannel;
use App\Services\Messaging\MetaMessagingService;
use Illuminate\Console\Command;

class RefreshMessagingTokens extends Command
{
    protected $signature = 'messaging:refresh-tokens';

    protected $description = 'Refresh messaging channel tokens (Meta) when possible.';

    public function handle(MetaMessagingService $meta): int
    {
        $channels = MessagingChannel::query()
            ->where('provider', MessagingProvider::Meta)
            ->whereNotNull('access_token')
            ->get();

        foreach ($channels as $channel) {
            $meta->refreshChannelToken($channel);
        }

        $this->info("Processed {$channels->count()} channel(s).");

        return self::SUCCESS;
    }
}
