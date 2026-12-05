<?php

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\AuthController;
use Modules\Identity\Http\PasswordRecoveryController;

Route::prefix('auth')->group(function (): void {
    Route::post('login', [AuthController::class, 'login']);
    Route::post('google', [AuthController::class, 'google']);
    Route::post('refresh', [AuthController::class, 'refresh']);
    Route::post('logout', [AuthController::class, 'logout'])->middleware(['auth:api', 'account.active:api']);
    Route::post('register', [AuthController::class, 'register']);
    Route::post('verify-email', [AuthController::class, 'verifyEmail']);
    Route::post('resend-code', [AuthController::class, 'resendCode']);
    Route::post('password/forgot', [PasswordRecoveryController::class, 'forgot']);
    Route::post('password/reset', [PasswordRecoveryController::class, 'reset']);
});
