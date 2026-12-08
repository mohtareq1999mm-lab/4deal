<?php

namespace Modules\Catalog;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Catalog\Console\EnsureGalleryFieldsCommand;
use Modules\Catalog\Contracts\CategoryUsage;
use Modules\Catalog\FieldTypes\FieldTypeRegistry;
use Modules\Catalog\Repositories\CategoryFieldRepository;
use Modules\Catalog\Repositories\CategoryRepository;
use Modules\Catalog\Repositories\EloquentCategoryFieldRepository;
use Modules\Catalog\Repositories\EloquentCategoryRepository;
use Modules\Catalog\Repositories\EloquentFieldTypeRepository;
use Modules\Catalog\Repositories\FieldTypeRepository;
use Modules\Catalog\Support\NoCategoryUsage;

class CatalogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        config(['catalog' => array_merge(config('catalog', []), require __DIR__.'/config/catalog.php')]);

        $this->app->singleton(FieldTypeRegistry::class, fn () => FieldTypeRegistry::discover());
        $this->app->bind(FieldTypeRepository::class, EloquentFieldTypeRepository::class);
        $this->app->bind(CategoryRepository::class, EloquentCategoryRepository::class);
        $this->app->bind(CategoryFieldRepository::class, EloquentCategoryFieldRepository::class);
        $this->app->bind(CategoryUsage::class, NoCategoryUsage::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/lang', 'catalog');
        $this->commands([EnsureGalleryFieldsCommand::class]);

        Route::prefix('api/v1')
            ->middleware('api')
            ->group(__DIR__.'/routes.php');
    }
}
