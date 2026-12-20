<?php

namespace Modules\Ads;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Ads\Console\BuildSitemapCommand;
use Modules\Ads\Console\CleanMediaCommand;
use Modules\Ads\Console\ExpireAdsCommand;
use Modules\Ads\Console\PurgeAdsCommand;
use Modules\Ads\Console\ReindexAdsCommand;
use Modules\Ads\Console\RotateCategoryQueuesCommand;
use Modules\Ads\Console\SearchCheckCommand;
use Modules\Ads\Events\AdMoved;
use Modules\Ads\Jobs\ReindexAds;
use Modules\Ads\Models\Ad;
use Modules\Ads\Repositories\AdLifecycleRepository;
use Modules\Ads\Repositories\AdMoveRepository;
use Modules\Ads\Repositories\AdQueueRepository;
use Modules\Ads\Repositories\AdRepository;
use Modules\Ads\Repositories\AdSearchRepository;
use Modules\Ads\Repositories\EloquentAdLifecycleRepository;
use Modules\Ads\Repositories\EloquentAdMoveRepository;
use Modules\Ads\Repositories\EloquentAdQueueRepository;
use Modules\Ads\Repositories\EloquentAdRepository;
use Modules\Ads\Repositories\EloquentAdSearchRepository;
use Modules\Ads\Repositories\EloquentHomePlacementRepository;
use Modules\Ads\Repositories\EloquentMediaUploadRepository;
use Modules\Ads\Repositories\EloquentPublicAdRepository;
use Modules\Ads\Repositories\HomePlacementRepository;
use Modules\Ads\Repositories\MediaUploadRepository;
use Modules\Ads\Repositories\MeilisearchPublicAdSearchRepository;
use Modules\Ads\Repositories\PublicAdRepository;
use Modules\Ads\Repositories\PublicAdSearchRepository;
use Modules\Ads\Services\AdQueueService;
use Modules\Ads\Services\StoppedAdService;
use Modules\Ads\Support\AdCategoryUsage;
use Modules\Ads\Support\AdLiveCount;
use Modules\Ads\Support\AdLocationUsage;
use Modules\Catalog\Contracts\CategoryLiveAds;
use Modules\Catalog\Contracts\CategoryUsage;
use Modules\Catalog\Events\CategorySubtreeMoved;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryFieldOption;
use Modules\Locations\Contracts\LocationLiveAds;
use Modules\Locations\Models\Location;
use Modules\Subscriptions\Events\SubscriptionGranted;
use Modules\Subscriptions\Models\Subscription;

class AdsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AdRepository::class, EloquentAdRepository::class);
        $this->app->bind(AdSearchRepository::class, EloquentAdSearchRepository::class);
        $this->app->bind(PublicAdSearchRepository::class, MeilisearchPublicAdSearchRepository::class);
        $this->app->bind(AdMoveRepository::class, EloquentAdMoveRepository::class);
        $this->app->bind(AdQueueRepository::class, EloquentAdQueueRepository::class);
        $this->app->bind(HomePlacementRepository::class, EloquentHomePlacementRepository::class);
        $this->app->bind(PublicAdRepository::class, EloquentPublicAdRepository::class);
        $this->app->bind(MediaUploadRepository::class, EloquentMediaUploadRepository::class);
        $this->app->bind(AdLifecycleRepository::class, EloquentAdLifecycleRepository::class);
        $this->app->bind(CategoryUsage::class, AdCategoryUsage::class);
        $this->app->bind(CategoryLiveAds::class, AdLiveCount::class);
        $this->app->bind(LocationLiveAds::class, AdLiveCount::class);
        $this->app->tag(AdLocationUsage::class, 'location.usage');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/Views', 'ads');
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->commands([BuildSitemapCommand::class, CleanMediaCommand::class, ExpireAdsCommand::class, PurgeAdsCommand::class, ReindexAdsCommand::class, RotateCategoryQueuesCommand::class, SearchCheckCommand::class]);

        Event::listen(SubscriptionGranted::class, fn (SubscriptionGranted $event) => app(StoppedAdService::class)->returnAfterGrant($event->subscription));

        // Search index (Epic 7 D5): an ad's own save is synced by Scout; these changes reach other ads.
        Event::listen(AdMoved::class, fn (AdMoved $event) => ReindexAds::dispatch(adIds: [$event->adId]));
        Event::listen(CategorySubtreeMoved::class, fn (CategorySubtreeMoved $event) => ReindexAds::dispatch(categoryRootIds: [$event->categoryId]));
        Category::updated(fn (Category $category) => $category->wasChanged(['name', 'hidden_at']) && ReindexAds::dispatch(categoryRootIds: [$category->id]));
        Location::updated(fn (Location $location) => $location->wasChanged(['name', 'hidden_at']) && ReindexAds::dispatch(locationIds: [$location->id]));
        CategoryFieldOption::updated(fn (CategoryFieldOption $option) => $option->wasChanged(['name', 'hidden_at']) && ReindexAds::dispatch(optionIds: [$option->id]));

        // Category-top queue (Epic 8 D1, D16): membership follows the ad's state and its subscription's status.
        // A listener must not return false: it would stop the listeners after it (Scout's index sync).
        Ad::saved(function (Ad $ad): void {
            if ($ad->wasRecentlyCreated || $ad->wasChanged(['status', 'category_id', 'subscription_id', 'expires_at'])) {
                app(AdQueueService::class)->sync($ad);
            }
        });
        Ad::deleted(function (Ad $ad): void {
            app(AdQueueService::class)->sync($ad);
        });
        Subscription::saved(function (Subscription $subscription): void {
            if ($subscription->wasChanged('status')) {
                app(AdQueueService::class)->syncSubscription($subscription->id);
            }
        });

        RateLimiter::for('ad-contact', fn (Request $request) => Limit::perMinute(30)->by($request->user('api')?->getAuthIdentifier() ?? $request->ip()));
        RateLimiter::for('ad-uploads', fn (Request $request) => Limit::perMinute(20)->by($request->user('api')?->getAuthIdentifier() ?? $request->ip()));

        Route::prefix('api/v1')
            ->middleware('api')
            ->group(__DIR__.'/routes.php');
    }
}
