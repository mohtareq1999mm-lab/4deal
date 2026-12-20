<?php

use Illuminate\Support\Facades\Route;
use Modules\Reviews\Http\AdminReviewController;
use Modules\Reviews\Http\ReviewController;

// The group is prefixed `api/v1` by ReviewsServiceProvider.
Route::get('ads/{ad}/reviews', [ReviewController::class, 'index'])->whereNumber('ad');

Route::middleware(['auth:api', 'account.active:api'])->group(function (): void {
    Route::post('ads/{ad}/reviews', [ReviewController::class, 'store'])->whereNumber('ad');
    Route::get('ads/{ad}/my-review', [ReviewController::class, 'show'])->whereNumber('ad');
    Route::put('ads/{ad}/my-review', [ReviewController::class, 'update'])->whereNumber('ad');
});

Route::prefix('admin/reviews')->middleware(['auth:admin', 'account.active:admin', 'admin.password_changed', 'permission:reviews.moderate'])->group(function (): void {
    Route::get('/', [AdminReviewController::class, 'index']);
    Route::post('bulk-approve', [AdminReviewController::class, 'bulkApprove']);
    Route::post('bulk-reject', [AdminReviewController::class, 'bulkReject']);
    Route::post('{review}/approve', [AdminReviewController::class, 'approve'])->whereNumber('review');
    Route::post('{review}/reject', [AdminReviewController::class, 'reject'])->whereNumber('review');
});
