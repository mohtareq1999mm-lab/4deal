<?php

use Illuminate\Support\Facades\Route;
use Modules\Admin\Http\AdminAuthController;
use Modules\Admin\Http\AdminController;

Route::prefix('admin/auth')->group(function (): void {
    Route::post('login', [AdminAuthController::class, 'login']);
    Route::post('verify', [AdminAuthController::class, 'verify']);
    Route::post('refresh', [AdminAuthController::class, 'refresh'])->middleware('throttle:admin-refresh');
    Route::middleware(['auth:admin', 'account.active:admin'])->group(function (): void {
        Route::post('change-password', [AdminAuthController::class, 'changePassword']);
        Route::post('backup-codes/regenerate', [AdminAuthController::class, 'regenerateBackupCodes'])->middleware('admin.password_changed');
    });
    Route::post('logout', [AdminAuthController::class, 'logout'])->middleware('auth.signout:admin');
});

Route::prefix('admin/invitations')->middleware('throttle:admin-invitation')->group(function (): void {
    Route::post('code', [AdminController::class, 'newInvitationCode']);
    Route::post('accept', [AdminController::class, 'acceptInvitation']);
});

Route::prefix('admin/admins')->middleware(['auth:admin', 'account.active:admin', 'admin.password_changed'])->group(function (): void {
    Route::get('/', [AdminController::class, 'index'])->middleware('permission:admins.view');
    Route::post('invitations', [AdminController::class, 'invite'])->middleware('permission:admins.invite');
    Route::post('{admin}/deactivate', [AdminController::class, 'deactivate'])->middleware('permission:admins.deactivate');
});
