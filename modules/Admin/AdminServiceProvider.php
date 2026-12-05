<?php

namespace Modules\Admin;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Admin\Console\CreateFirstAdminCommand;

class AdminServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        config(['admin' => array_merge(config('admin', []), require __DIR__.'/config/admin.php')]);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/lang', 'admin');
        $this->commands([CreateFirstAdminCommand::class]);

        Route::prefix('api/v1')
            ->middleware('api')
            ->group(__DIR__.'/routes.php');
    }
}
