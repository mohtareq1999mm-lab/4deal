<?php

namespace Modules\Authorization;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Authorization\Console\SyncPermissionsCommand;
use Spatie\Permission\Middleware\PermissionMiddleware;

class AuthorizationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/lang', 'authorization');
        $this->commands([SyncPermissionsCommand::class]);

        Route::aliasMiddleware('permission', PermissionMiddleware::class);

        Route::prefix('api/v1')
            ->middleware('api')
            ->group(__DIR__.'/routes.php');
    }
}
