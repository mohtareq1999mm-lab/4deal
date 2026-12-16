<?php

namespace Modules\Subscriptions;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Subscriptions\Console\SubscriptionTickCommand;
use Modules\Subscriptions\Repositories\EloquentPackageRepository;
use Modules\Subscriptions\Repositories\EloquentSubscriptionRepository;
use Modules\Subscriptions\Repositories\PackageRepository;
use Modules\Subscriptions\Repositories\SubscriptionRepository;

class SubscriptionsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PackageRepository::class, EloquentPackageRepository::class);
        $this->app->bind(SubscriptionRepository::class, EloquentSubscriptionRepository::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/Views', 'subscriptions');
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->commands([SubscriptionTickCommand::class]);

        Route::prefix('api/v1')
            ->middleware('api')
            ->group(__DIR__.'/routes.php');
    }
}
