<?php

namespace App\Providers;

use App\Support\Queue\FailedJobAlerter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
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
        // Every API route gets this broad limit; sensitive routes add a stricter named limiter in their module.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(240)->by($request->ip()));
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
