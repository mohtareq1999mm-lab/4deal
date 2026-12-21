<?php

namespace Modules\Reviews;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Ads\Contracts\AdvertiserRatings;
use Modules\Ads\Events\AdPurged;
use Modules\Reviews\Repositories\EloquentReviewRepository;
use Modules\Reviews\Repositories\ReviewRepository;
use Modules\Reviews\Services\ReviewService;
use Modules\Reviews\Support\StoredAdvertiserRatings;

/**
 * Reviews of ads and their advertisers (Epic 9).
 */
class ReviewsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ReviewRepository::class, EloquentReviewRepository::class);
        $this->app->bind(AdvertiserRatings::class, StoredAdvertiserRatings::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadViewsFrom(__DIR__.'/Views', 'reviews');

        Event::listen(AdPurged::class, fn () => app(ReviewService::class)->clearPurgedAds());

        Route::prefix('api/v1')
            ->middleware('api')
            ->group(__DIR__.'/routes.php');
    }
}
