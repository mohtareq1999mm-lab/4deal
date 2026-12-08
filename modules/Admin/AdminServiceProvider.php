<?php

namespace Modules\Admin;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Admin\Console\CreateFirstAdminCommand;
use Modules\Admin\Http\Middleware\EnsurePasswordChanged;
use Modules\Admin\Repositories\AdminBackupCodeRepository;
use Modules\Admin\Repositories\AdminRepository;
use Modules\Admin\Repositories\EloquentAdminBackupCodeRepository;
use Modules\Admin\Repositories\EloquentAdminRepository;

class AdminServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        config(['admin' => array_merge(config('admin', []), require __DIR__.'/config/admin.php')]);

        $this->app->bind(AdminRepository::class, EloquentAdminRepository::class);
        $this->app->bind(AdminBackupCodeRepository::class, EloquentAdminBackupCodeRepository::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/lang', 'admin');
        $this->loadViewsFrom(__DIR__.'/Views', 'admin');
        $this->commands([CreateFirstAdminCommand::class]);

        foreach (['admin-refresh' => 30, 'admin-invitation' => 10] as $name => $perMinute) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute($perMinute)->by($request->ip()));
        }

        Route::aliasMiddleware('admin.password_changed', EnsurePasswordChanged::class);

        Route::prefix('api/v1')
            ->middleware('api')
            ->group(__DIR__.'/routes.php');
    }
}
