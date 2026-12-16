<?php

namespace Modules\Subscriptions\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Modules\Subscriptions\Services\SubscriptionTickService;

#[Signature('subscriptions:tick')]
#[Description('Hourly and safe to run twice: start due subscriptions, send the 7-day and 1-day reminders, end finished subscriptions and stop their ads, then run the choice windows and the grace period of stopped ads.')]
class SubscriptionTickCommand extends Command
{
    public function handle(SubscriptionTickService $tick): int
    {
        $done = $tick->run();
        $this->info("{$done['started']} started, {$done['reminded']} reminded, {$done['ended']} ended, {$done['chosen']} choices applied, {$done['deleted']} ads deleted, {$done['graced']} grace reminders.");

        return self::SUCCESS;
    }
}
