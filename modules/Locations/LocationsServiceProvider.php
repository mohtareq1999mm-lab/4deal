<?php

namespace Modules\Locations;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Locations\Contracts\LocationUsage;
use Modules\Locations\Repositories\EloquentLocationRepository;
use Modules\Locations\Repositories\LocationRepository;
use Modules\Locations\Support\AnyLocationUsage;

class LocationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(LocationRepository::class, EloquentLocationRepository::class);
        $this->app->when(AnyLocationUsage::class)->needs('$adapters')->giveTagged('location.usage');
        $this->app->bind(LocationUsage::class, AnyLocationUsage::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Route::prefix('api/v1')
            ->middleware('api')
            ->group(__DIR__.'/routes.php');
    }
}
