<?php

use Illuminate\Support\Facades\Route;
use Modules\Ads\Http\AdController;
use Modules\Ads\Http\AdminAdController;
use Modules\Ads\Http\AdminAdMoveController;
use Modules\Ads\Http\MediaUploadController;
use Modules\Ads\Http\OwnerAdController;

// The group is prefixed `api/v1` by AdsServiceProvider.
Route::middleware(['auth:api', 'account.active:api'])->group(function (): void {
    Route::post('ads/uploads', [MediaUploadController::class, 'store'])->middleware('throttle:ad-uploads');
    Route::post('ads', [AdController::class, 'store']);
    Route::get('me/ads', [OwnerAdController::class, 'index']);
    Route::get('me/ads/{ad}', [OwnerAdController::class, 'show'])->whereNumber('ad');
    Route::get('me/allowance', [OwnerAdController::class, 'allowance']);
});

Route::prefix('admin/ads')->middleware(['auth:admin', 'account.active:admin', 'admin.password_changed', 'permission:ads.review'])->group(function (): void {
    Route::get('review-queue', [AdminAdController::class, 'queue']);
    Route::get('/', [AdminAdController::class, 'index']);
    Route::get('{ad}', [AdminAdController::class, 'show'])->whereNumber('ad');
    Route::post('{ad}/approve', [AdminAdController::class, 'approve'])->whereNumber('ad');
    Route::post('{ad}/reject', [AdminAdController::class, 'reject'])->whereNumber('ad');
});

Route::prefix('admin/ads')->middleware(['auth:admin', 'account.active:admin', 'admin.password_changed', 'permission:ads.move'])->group(function (): void {
    Route::post('move-batches', [AdminAdMoveController::class, 'startBatch']);
    Route::get('move-batches/{batch}', [AdminAdMoveController::class, 'showBatch'])->whereNumber('batch');
    Route::post('{ad}/move', [AdminAdMoveController::class, 'move'])->whereNumber('ad');
});
