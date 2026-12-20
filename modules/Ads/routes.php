<?php

use Illuminate\Support\Facades\Route;
use Modules\Ads\Http\AdController;
use Modules\Ads\Http\AdEditController;
use Modules\Ads\Http\AdminAdController;
use Modules\Ads\Http\AdminAdMoveController;
use Modules\Ads\Http\AdminAdSuspensionController;
use Modules\Ads\Http\AdminHomePlacementController;
use Modules\Ads\Http\AdminQueueController;
use Modules\Ads\Http\MediaUploadController;
use Modules\Ads\Http\OwnerAdController;
use Modules\Ads\Http\OwnerAdLifecycleController;
use Modules\Ads\Http\PublicAdController;
use Modules\Ads\Http\PublicAdSearchController;

// The group is prefixed `api/v1` by AdsServiceProvider.
Route::middleware(['auth:api', 'account.active:api'])->group(function (): void {
    Route::post('ads/uploads', [MediaUploadController::class, 'store'])->middleware('throttle:ad-uploads');
    Route::post('ads', [AdController::class, 'store']);
    Route::get('me/ads', [OwnerAdController::class, 'index']);
    Route::get('me/ads/{ad}', [OwnerAdController::class, 'show'])->whereNumber('ad');
    Route::get('me/allowance', [OwnerAdController::class, 'allowance']);
    Route::post('me/ads/{ad}/pause', [OwnerAdLifecycleController::class, 'pause'])->whereNumber('ad');
    Route::post('me/ads/{ad}/resume', [OwnerAdLifecycleController::class, 'resume'])->whereNumber('ad');
    Route::put('me/ads/{ad}/home-page', [OwnerAdLifecycleController::class, 'homePage'])->whereNumber('ad');
    Route::post('me/ads/{ad}/renew', [OwnerAdLifecycleController::class, 'renew'])->whereNumber('ad');
    Route::post('me/ads/{ad}/move-to-subscription', [OwnerAdLifecycleController::class, 'moveToSubscription'])->whereNumber('ad');
    Route::delete('me/ads/{ad}', [OwnerAdLifecycleController::class, 'destroy'])->whereNumber('ad');
    Route::put('me/ads/{ad}', [AdEditController::class, 'update'])->whereNumber('ad');
    Route::post('me/ads/{ad}/replace', [AdEditController::class, 'replace'])->whereNumber('ad');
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

Route::prefix('admin/ads')->middleware(['auth:admin', 'account.active:admin', 'admin.password_changed', 'permission:ads.suspend'])->group(function (): void {
    Route::post('{ad}/suspend', [AdminAdSuspensionController::class, 'suspend'])->whereNumber('ad');
    Route::post('{ad}/reinstate', [AdminAdSuspensionController::class, 'reinstate'])->whereNumber('ad');
});

Route::prefix('admin/placements/categories/{category}/queue')->whereNumber('category')->middleware(['auth:admin', 'account.active:admin', 'admin.password_changed', 'permission:placements.manage'])->group(function (): void {
    Route::get('/', [AdminQueueController::class, 'show']);
    Route::put('order', [AdminQueueController::class, 'reorder']);
    Route::put('pins/{ad}', [AdminQueueController::class, 'pin'])->whereNumber('ad');
    Route::delete('pins/{ad}', [AdminQueueController::class, 'unpin'])->whereNumber('ad');
});

Route::prefix('admin/placements/home')->middleware(['auth:admin', 'account.active:admin', 'admin.password_changed', 'permission:placements.manage'])->group(function (): void {
    Route::get('/', [AdminHomePlacementController::class, 'index']);
    Route::post('/', [AdminHomePlacementController::class, 'store']);
    Route::get('eligible', [AdminHomePlacementController::class, 'eligible']);
    Route::put('order', [AdminHomePlacementController::class, 'reorder']);
    Route::put('{placement}', [AdminHomePlacementController::class, 'update'])->whereNumber('placement');
    Route::delete('{placement}', [AdminHomePlacementController::class, 'destroy'])->whereNumber('placement');
});

Route::get('ads', [PublicAdSearchController::class, 'index']);

// `{ad}` is the number or `{number}-{anything}` (D35); the controller takes the number.
Route::get('ads/{ad}', [PublicAdController::class, 'show'])->where('ad', '\d+(-.*)?');
Route::middleware(['auth:api', 'account.active:api', 'throttle:ad-contact'])->group(function (): void {
    Route::post('ads/{ad}/contact', [PublicAdController::class, 'reveal'])->where('ad', '\d+(-.*)?');
    Route::post('ads/{ad}/contact-events', [PublicAdController::class, 'recordEvent'])->where('ad', '\d+(-.*)?');
});
