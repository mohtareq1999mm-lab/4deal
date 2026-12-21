<?php

namespace Modules\Reports;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Reports\Repositories\EloquentReportRepository;
use Modules\Reports\Repositories\ReportRepository;

/**
 * Reports of ads and report reasons (Epic 9).
 */
class ReportsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ReportRepository::class, EloquentReportRepository::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        // D17: 10 reports per user per hour; the 11th answers 429.
        RateLimiter::for('reports', fn (Request $request) => Limit::perHour(10)->by($request->user('api')?->getAuthIdentifier() ?? $request->ip()));

        Route::prefix('api/v1')
            ->middleware('api')
            ->group(__DIR__.'/routes.php');
    }
}
