<?php

use Illuminate\Support\Facades\Route;
use Modules\Payments\Http\PaymentMethodController;
use Modules\Payments\Http\PaymentRequestController;

Route::middleware(['auth:api', 'account.active:api'])->group(function (): void {
    Route::get('payment-methods', PaymentMethodController::class);

    Route::post('me/payment-requests', [PaymentRequestController::class, 'store'])->middleware('throttle:payment-requests');
    Route::get('me/payment-requests', [PaymentRequestController::class, 'index']);
    Route::prefix('me/payment-requests/{paymentRequest}')->whereNumber('paymentRequest')->group(function (): void {
        Route::get('/', [PaymentRequestController::class, 'show']);
        Route::get('proof', [PaymentRequestController::class, 'proof']);
        Route::post('cancel', [PaymentRequestController::class, 'cancel']);
    });
});
