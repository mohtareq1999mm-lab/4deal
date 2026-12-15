<?php

namespace Modules\Subscriptions\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Modules\Subscriptions\Services\SubscriptionTickService;

#[Signature('subscriptions:tick')]
#[Description('Hourly and safe to run twice: start due subscriptions, send the 7-day and 1-day reminders, end finished subscriptions and stop their ads.')]
class SubscriptionTickCommand extends Command
{
    public function handle(SubscriptionTickService $tick): int
    {
        $done = $tick->run();
        $this->info("{$done['started']} started, {$done['reminded']} reminded, {$done['ended']} ended.");

        return self::SUCCESS;
    }
}
