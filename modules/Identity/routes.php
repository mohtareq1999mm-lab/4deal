<?php

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\AccountController;
use Modules\Identity\Http\AdminUserController;
use Modules\Identity\Http\AuthController;
use Modules\Identity\Http\PasswordRecoveryController;

Route::prefix('auth')->group(function (): void {
    Route::post('login', [AuthController::class, 'login']);
    Route::post('google', [AuthController::class, 'google'])->middleware('throttle:auth-google');
    Route::post('refresh', [AuthController::class, 'refresh'])->middleware('throttle:auth-refresh');
    Route::post('logout', [AuthController::class, 'logout'])->middleware('auth.signout:api');
    Route::post('register', [AuthController::class, 'register']);
    Route::post('verify-email', [AuthController::class, 'verifyEmail']);
    Route::post('resend-code', [AuthController::class, 'resendCode']);
    Route::post('password/forgot', [PasswordRecoveryController::class, 'forgot']);
    Route::post('password/reset', [PasswordRecoveryController::class, 'reset'])->middleware('throttle:password-reset');
});

Route::prefix('admin/users')->middleware(['auth:admin', 'account.active:admin', 'admin.password_changed'])->group(function (): void {
    Route::get('/', [AdminUserController::class, 'index'])->middleware('permission:users.view');
    Route::get('{user}', [AdminUserController::class, 'show'])->middleware('permission:users.view')->whereNumber('user');
    Route::post('{user}/suspend', [AdminUserController::class, 'suspend'])->middleware('permission:users.suspend')->whereNumber('user');
    Route::post('{user}/reactivate', [AdminUserController::class, 'reactivate'])->middleware('permission:users.activate')->whereNumber('user');
    Route::post('{user}/release-mobile', [AdminUserController::class, 'releaseMobile'])->middleware('permission:users.release_mobile')->whereNumber('user');
});

Route::prefix('me')->middleware(['auth:api', 'account.active:api'])->group(function (): void {
    Route::put('password', [AccountController::class, 'changePassword']);
    Route::post('email/request', [AccountController::class, 'requestEmailChange']);
    Route::post('email/confirm', [AccountController::class, 'confirmEmailChange']);
    Route::put('mobile', [AccountController::class, 'changeMobile']);
    Route::patch('language', [AccountController::class, 'changeLanguage']);
    Route::put('area', [AccountController::class, 'changeArea']);
});
