<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Modules\Identity\Jobs\PurgeExpiredPendingUsers;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('queue:prune-failed --hours=720')->daily()->withoutOverlapping()->onOneServer();
Schedule::job(new PurgeExpiredPendingUsers)->hourly()->onOneServer();
