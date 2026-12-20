<?php

namespace Modules\Settings;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Settings\Repositories\EloquentHomeSectionRepository;
use Modules\Settings\Repositories\EloquentLegalDocumentRepository;
use Modules\Settings\Repositories\EloquentSettingRepository;
use Modules\Settings\Repositories\HomeSectionRepository;
use Modules\Settings\Repositories\LegalDocumentRepository;
use Modules\Settings\Repositories\SettingRepository;
use Spatie\Translatable\Translatable;

class SettingsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SettingRepository::class, EloquentSettingRepository::class);
        $this->app->bind(LegalDocumentRepository::class, EloquentLegalDocumentRepository::class);
        $this->app->bind(HomeSectionRepository::class, EloquentHomeSectionRepository::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadViewsFrom(__DIR__.'/Views', 'settings');

        // Translatable content shows the Arabic text when the English one is missing (E1-07 criterion 4).
        app(Translatable::class)->fallback('ar');

        Route::prefix('api/v1')
            ->middleware('api')
            ->group(__DIR__.'/routes.php');
    }
}
