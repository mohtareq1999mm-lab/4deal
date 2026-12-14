<?php

use Illuminate\Support\Facades\Route;
use Modules\Ads\Http\AdController;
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
