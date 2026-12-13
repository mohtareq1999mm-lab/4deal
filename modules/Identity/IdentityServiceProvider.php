<?php

namespace Modules\Identity;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Identity\Http\Middleware\AuthenticateForSignOut;
use Modules\Identity\Http\Middleware\EnsureAccountActive;
use Modules\Identity\Repositories\EloquentOneTimePasswordRepository;
use Modules\Identity\Repositories\EloquentRefreshTokenRepository;
use Modules\Identity\Repositories\EloquentUserRepository;
use Modules\Identity\Repositories\OneTimePasswordRepository;
use Modules\Identity\Repositories\RefreshTokenRepository;
use Modules\Identity\Repositories\UserRepository;
use Modules\Identity\Support\UserLocationUsage;
use Modules\Locations\Contracts\LocationUsage;

class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        config(['jwt' => array_merge(config('jwt', []), require __DIR__.'/config/jwt.php')]);
        config(['identity' => require __DIR__.'/config/identity.php']);
        config(['one-time-passwords' => array_merge(config('one-time-passwords', []), require __DIR__.'/config/one-time-passwords.php')]);

        $this->app->bind(UserRepository::class, EloquentUserRepository::class);
        $this->app->bind(RefreshTokenRepository::class, EloquentRefreshTokenRepository::class);
        $this->app->bind(OneTimePasswordRepository::class, EloquentOneTimePasswordRepository::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadViewsFrom(__DIR__.'/Views', 'identity');

        foreach (['auth-refresh' => 30, 'auth-google' => 20, 'password-reset' => 10] as $name => $perMinute) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute($perMinute)->by($request->ip()));
        }

        // Replaces the default bound by LocationsServiceProvider::register(), which runs before any boot().
        $this->app->bind(LocationUsage::class, UserLocationUsage::class);

        Route::aliasMiddleware('account.active', EnsureAccountActive::class);
        Route::aliasMiddleware('auth.signout', AuthenticateForSignOut::class);

        Route::prefix('api/v1')
            ->middleware('api')
            ->group(__DIR__.'/routes.php');
    }
}
