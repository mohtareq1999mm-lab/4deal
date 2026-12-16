<?php

namespace Modules\Payments;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Payments\Repositories\EloquentInvoiceRepository;
use Modules\Payments\Repositories\EloquentPaymentRequestRepository;
use Modules\Payments\Repositories\InvoiceRepository;
use Modules\Payments\Repositories\PaymentRequestRepository;

class PaymentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PaymentRequestRepository::class, EloquentPaymentRequestRepository::class);
        $this->app->bind(InvoiceRepository::class, EloquentInvoiceRepository::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/Views', 'payments');
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        RateLimiter::for('payment-requests', fn (Request $request) => Limit::perHour(10)->by($request->user('api')?->getAuthIdentifier() ?? $request->ip()));

        Route::prefix('api/v1')
            ->middleware('api')
            ->group(__DIR__.'/routes.php');
    }
}
