<?php

use Illuminate\Support\Facades\Route;
use Modules\Admin\Http\AdminAuthController;

Route::prefix('admin/auth')->group(function (): void {
    Route::post('login', [AdminAuthController::class, 'login']);
    Route::post('verify', [AdminAuthController::class, 'verify']);
    Route::post('refresh', [AdminAuthController::class, 'refresh']);
    Route::post('logout', [AdminAuthController::class, 'logout'])->middleware(['auth:admin', 'account.active:admin']);
});
