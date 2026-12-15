<?php

use Illuminate\Support\Facades\Route;
use Modules\Subscriptions\Http\PackageController;
use Modules\Subscriptions\Http\PublicPackageController;

Route::get('packages', PublicPackageController::class);

Route::prefix('admin/packages')->middleware(['auth:admin', 'account.active:admin', 'admin.password_changed', 'permission:packages.manage'])->group(function (): void {
    Route::get('/', [PackageController::class, 'index']);
    Route::post('/', [PackageController::class, 'store']);
    Route::put('{package}', [PackageController::class, 'update']);
    Route::post('{package}/stop-selling', [PackageController::class, 'stopSelling']);
    Route::post('{package}/put-on-sale', [PackageController::class, 'putOnSale']);
});
