<?php

use Illuminate\Support\Facades\Route;
use Modules\Payments\Http\AdminPaymentRequestController;
use Modules\Payments\Http\InvoiceController;
use Modules\Payments\Http\PaymentMethodController;
use Modules\Payments\Http\PaymentRequestController;

Route::prefix('admin/payment-requests')->middleware(['auth:admin', 'account.active:admin', 'admin.password_changed'])->whereNumber('paymentRequest')->group(function (): void {
    Route::get('/', [AdminPaymentRequestController::class, 'index'])->middleware('permission:payments.view');
    Route::get('{paymentRequest}', [AdminPaymentRequestController::class, 'show'])->middleware('permission:payments.view');
    Route::get('{paymentRequest}/proof', [AdminPaymentRequestController::class, 'proof'])->middleware('permission:payments.view');
    Route::post('{paymentRequest}/approve', [AdminPaymentRequestController::class, 'approve'])->middleware('permission:payments.approve');
    Route::post('{paymentRequest}/reject', [AdminPaymentRequestController::class, 'reject'])->middleware('permission:payments.reject');
});

Route::middleware(['auth:api', 'account.active:api'])->group(function (): void {
    Route::get('payment-methods', PaymentMethodController::class);

    Route::post('me/payment-requests', [PaymentRequestController::class, 'store'])->middleware('throttle:payment-requests');
    Route::get('me/payment-requests', [PaymentRequestController::class, 'index']);
    Route::prefix('me/payment-requests/{paymentRequest}')->whereNumber('paymentRequest')->group(function (): void {
        Route::get('/', [PaymentRequestController::class, 'show']);
        Route::get('proof', [PaymentRequestController::class, 'proof']);
        Route::post('cancel', [PaymentRequestController::class, 'cancel']);
    });

    Route::get('me/invoices', [InvoiceController::class, 'index']);
    Route::prefix('me/invoices/{invoice}')->whereNumber('invoice')->group(function (): void {
        Route::get('/', [InvoiceController::class, 'show']);
        Route::get('pdf', [InvoiceController::class, 'pdf']);
    });
});
