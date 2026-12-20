<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Modules\Identity\Jobs\PurgeExpiredPendingUsers;
use Modules\Identity\Models\OneTimePassword;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('queue:prune-failed --hours=720')->daily()->withoutOverlapping()->onOneServer();
Schedule::command('ads:clean-media')->daily()->withoutOverlapping()->onOneServer();
Schedule::command('ads:expire')->dailyAt('00:05')->timezone(config('app.business_timezone'))->withoutOverlapping()->onOneServer();
Schedule::command('subscriptions:tick')->hourly()->timezone(config('app.business_timezone'))->withoutOverlapping()->onOneServer();
Schedule::command('ads:rotate-queues')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('search:check')->everyMinute()->onOneServer();
Schedule::command('sitemap:build')->dailyAt('01:00')->timezone(config('app.business_timezone'))->withoutOverlapping()->onOneServer();
Schedule::command('ads:purge')->daily()->withoutOverlapping()->onOneServer();
Schedule::job(new PurgeExpiredPendingUsers)->hourly()->onOneServer();
Schedule::command('model:prune', ['--model' => [OneTimePassword::class]])->daily()->onOneServer();
