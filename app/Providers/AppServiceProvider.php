<?php

namespace App\Providers;

use App\Support\Queue\FailedJobAlerter;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Carbon::serializeUsing(fn (Carbon $date) => $date->clone()->utc()->format('Y-m-d\TH:i:s\Z'));
        Event::listen(JobFailed::class, function (JobFailed $event): void {
            try {
                app(FailedJobAlerter::class)->recordFailure($event->job->resolveName(), $event->exception->getMessage());
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }
}
