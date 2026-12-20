<?php

use Illuminate\Support\Facades\Route;
use Modules\Reviews\Http\ReviewController;

// The group is prefixed `api/v1` by ReviewsServiceProvider.
Route::middleware(['auth:api', 'account.active:api'])->group(function (): void {
    Route::post('ads/{ad}/reviews', [ReviewController::class, 'store'])->whereNumber('ad');
    Route::get('ads/{ad}/my-review', [ReviewController::class, 'show'])->whereNumber('ad');
    Route::put('ads/{ad}/my-review', [ReviewController::class, 'update'])->whereNumber('ad');
});
