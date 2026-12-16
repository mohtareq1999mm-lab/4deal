<?php

namespace Modules\Ads;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Ads\Console\CleanMediaCommand;
use Modules\Ads\Console\ExpireAdsCommand;
use Modules\Ads\Console\PurgeAdsCommand;
use Modules\Ads\Repositories\AdLifecycleRepository;
use Modules\Ads\Repositories\AdMoveRepository;
use Modules\Ads\Repositories\AdRepository;
use Modules\Ads\Repositories\EloquentAdLifecycleRepository;
use Modules\Ads\Repositories\EloquentAdMoveRepository;
use Modules\Ads\Repositories\EloquentAdRepository;
use Modules\Ads\Repositories\EloquentMediaUploadRepository;
use Modules\Ads\Repositories\EloquentPublicAdRepository;
use Modules\Ads\Repositories\MediaUploadRepository;
use Modules\Ads\Repositories\PublicAdRepository;
use Modules\Ads\Services\StoppedAdService;
use Modules\Ads\Support\AdCategoryUsage;
use Modules\Ads\Support\AdLocationUsage;
use Modules\Catalog\Contracts\CategoryUsage;
use Modules\Subscriptions\Events\SubscriptionGranted;

class AdsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AdRepository::class, EloquentAdRepository::class);
        $this->app->bind(AdMoveRepository::class, EloquentAdMoveRepository::class);
        $this->app->bind(PublicAdRepository::class, EloquentPublicAdRepository::class);
        $this->app->bind(MediaUploadRepository::class, EloquentMediaUploadRepository::class);
        $this->app->bind(AdLifecycleRepository::class, EloquentAdLifecycleRepository::class);
        $this->app->bind(CategoryUsage::class, AdCategoryUsage::class);
        $this->app->tag(AdLocationUsage::class, 'location.usage');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/Views', 'ads');
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->commands([CleanMediaCommand::class, ExpireAdsCommand::class, PurgeAdsCommand::class]);

        Event::listen(SubscriptionGranted::class, fn (SubscriptionGranted $event) => app(StoppedAdService::class)->returnAfterGrant($event->subscription));

        RateLimiter::for('ad-contact', fn (Request $request) => Limit::perMinute(30)->by($request->user('api')?->getAuthIdentifier() ?? $request->ip()));
        RateLimiter::for('ad-uploads', fn (Request $request) => Limit::perMinute(20)->by($request->user('api')?->getAuthIdentifier() ?? $request->ip()));

        Route::prefix('api/v1')
            ->middleware('api')
            ->group(__DIR__.'/routes.php');
    }
}
