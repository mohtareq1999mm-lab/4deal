<?php

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\AccountController;
use Modules\Identity\Http\AuthController;
use Modules\Identity\Http\PasswordRecoveryController;

Route::prefix('auth')->group(function (): void {
    Route::post('login', [AuthController::class, 'login']);
    Route::post('refresh', [AuthController::class, 'refresh']);
    Route::post('logout', [AuthController::class, 'logout'])->middleware(['auth:api', 'account.active:api']);
    Route::post('register', [AuthController::class, 'register']);
    Route::post('verify-email', [AuthController::class, 'verifyEmail']);
    Route::post('resend-code', [AuthController::class, 'resendCode']);
    Route::post('password/forgot', [PasswordRecoveryController::class, 'forgot']);
    Route::post('password/reset', [PasswordRecoveryController::class, 'reset']);
});

Route::prefix('me')->middleware(['auth:api', 'account.active:api'])->group(function (): void {
    Route::put('password', [AccountController::class, 'changePassword']);
    Route::post('email/request', [AccountController::class, 'requestEmailChange']);
    Route::post('email/confirm', [AccountController::class, 'confirmEmailChange']);
    Route::put('mobile', [AccountController::class, 'changeMobile']);
    Route::patch('language', [AccountController::class, 'changeLanguage']);
});
