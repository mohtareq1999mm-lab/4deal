<?php

namespace Modules\Coupons;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Coupons\Repositories\CouponBatchRepository;
use Modules\Coupons\Repositories\CouponRepository;
use Modules\Coupons\Repositories\EloquentCouponBatchRepository;
use Modules\Coupons\Repositories\EloquentCouponRepository;
use Modules\Coupons\Repositories\EloquentPartnerRepository;
use Modules\Coupons\Repositories\PartnerRepository;

class CouponsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PartnerRepository::class, EloquentPartnerRepository::class);
        $this->app->bind(CouponBatchRepository::class, EloquentCouponBatchRepository::class);
        $this->app->bind(CouponRepository::class, EloquentCouponRepository::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Route::prefix('api/v1')
            ->middleware('api')
            ->group(__DIR__.'/routes.php');
    }
}
