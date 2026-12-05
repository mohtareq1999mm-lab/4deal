<?php

namespace Modules\Identity;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The package merges its own defaults first; module values win.
        config(['jwt' => array_merge(config('jwt', []), require __DIR__.'/config/jwt.php')]);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Route::prefix('api/v1')
            ->middleware('api')
            ->group(__DIR__.'/routes.php');
    }
}
