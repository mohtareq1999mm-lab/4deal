<?php

namespace Modules\Reviews;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Reviews\Repositories\EloquentReviewRepository;
use Modules\Reviews\Repositories\ReviewRepository;

/**
 * Reviews of ads and their advertisers (Epic 9).
 */
class ReviewsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ReviewRepository::class, EloquentReviewRepository::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadViewsFrom(__DIR__.'/Views', 'reviews');

        Route::prefix('api/v1')
            ->middleware('api')
            ->group(__DIR__.'/routes.php');
    }
}
