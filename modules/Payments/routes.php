<?php

use Illuminate\Support\Facades\Route;
use Modules\Payments\Http\PaymentMethodController;

Route::middleware(['auth:api', 'account.active:api'])->get('payment-methods', PaymentMethodController::class);
