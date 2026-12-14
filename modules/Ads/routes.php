<?php

use Illuminate\Support\Facades\Route;
use Modules\Ads\Http\MediaUploadController;

// The group is prefixed `api/v1` by AdsServiceProvider.
Route::post('ads/uploads', [MediaUploadController::class, 'store'])->middleware(['auth:api', 'account.active:api', 'throttle:ad-uploads']);
