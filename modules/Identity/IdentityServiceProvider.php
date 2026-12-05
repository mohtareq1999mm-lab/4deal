<?php

namespace Modules\Identity;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Identity\Http\Middleware\EnsureAccountActive;
use Modules\Identity\Repositories\EloquentUserRepository;
use Modules\Identity\Repositories\UserRepositoryInterface;

class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        config(['jwt' => array_merge(config('jwt', []), require __DIR__.'/config/jwt.php')]);
        config(['identity' => require __DIR__.'/config/identity.php']);

        $this->app->bind(UserRepositoryInterface::class, EloquentUserRepository::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadViewsFrom(__DIR__.'/Views', 'identity');

        Route::aliasMiddleware('account.active', EnsureAccountActive::class);

        Route::prefix('api/v1')
            ->middleware('api')
            ->group(__DIR__.'/routes.php');
    }
}
