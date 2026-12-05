<?php

use Illuminate\Support\Facades\Route;
use Modules\Admin\Http\AdminAuthController;

Route::prefix('admin/auth')->group(function (): void {
    Route::post('login', [AdminAuthController::class, 'login']);
    Route::post('verify', [AdminAuthController::class, 'verify']);
    Route::post('refresh', [AdminAuthController::class, 'refresh']);
    Route::middleware(['auth:admin', 'account.active:admin'])->group(function (): void {
        Route::post('change-password', [AdminAuthController::class, 'changePassword']);
        Route::post('backup-codes/regenerate', [AdminAuthController::class, 'regenerateBackupCodes']);
    });
    Route::post('logout', [AdminAuthController::class, 'logout'])->middleware(['auth:admin', 'account.active:admin']);
});
