<?php

use Illuminate\Support\Facades\Route;
use Modules\Locations\Http\LocationController;
use Modules\Locations\Http\PublicLocationController;

Route::get('locations', PublicLocationController::class);

Route::prefix('admin/locations')->middleware(['auth:admin', 'account.active:admin', 'admin.password_changed', 'permission:locations.manage'])->group(function (): void {
    Route::get('/', [LocationController::class, 'index']);
    Route::post('/', [LocationController::class, 'store']);
    Route::put('reorder', [LocationController::class, 'reorder']);
    Route::patch('{location}', [LocationController::class, 'update']);
    Route::post('{location}/hide', [LocationController::class, 'hide']);
    Route::post('{location}/show', [LocationController::class, 'show']);
    Route::delete('{location}', [LocationController::class, 'destroy']);
});
