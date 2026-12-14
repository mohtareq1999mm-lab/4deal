<?php

namespace Modules\Ads;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Ads\Repositories\AdRepository;
use Modules\Ads\Repositories\EloquentAdRepository;
use Modules\Ads\Support\AdCategoryUsage;
use Modules\Ads\Support\AdLocationUsage;
use Modules\Catalog\Contracts\CategoryUsage;

class AdsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AdRepository::class, EloquentAdRepository::class);
        $this->app->bind(CategoryUsage::class, AdCategoryUsage::class);
        $this->app->tag(AdLocationUsage::class, 'location.usage');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Route::prefix('api/v1')
            ->middleware('api')
            ->group(__DIR__.'/routes.php');
    }
}
