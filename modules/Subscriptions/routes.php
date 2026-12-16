<?php

use Illuminate\Support\Facades\Route;
use Modules\Subscriptions\Http\PackageController;
use Modules\Subscriptions\Http\PublicPackageController;
use Modules\Subscriptions\Http\SubscriptionController;
use Modules\Subscriptions\Http\SubscriptionGiftController;

Route::get('packages', PublicPackageController::class);

Route::prefix('admin/packages')->middleware(['auth:admin', 'account.active:admin', 'admin.password_changed', 'permission:packages.manage'])->group(function (): void {
    Route::get('/', [PackageController::class, 'index']);
    Route::post('/', [PackageController::class, 'store']);
    Route::put('{package}', [PackageController::class, 'update']);
    Route::post('{package}/stop-selling', [PackageController::class, 'stopSelling']);
    Route::post('{package}/put-on-sale', [PackageController::class, 'putOnSale']);
});

Route::middleware(['auth:api', 'account.active:api'])->group(function (): void {
    Route::get('me/subscriptions', [SubscriptionController::class, 'mine']);
    Route::post('me/subscriptions/{subscription}/choice', [SubscriptionController::class, 'choose'])->whereNumber('subscription');
});

Route::prefix('admin/users/{user}')->whereNumber('user')->middleware(['auth:admin', 'account.active:admin', 'admin.password_changed'])->group(function (): void {
    Route::get('subscriptions', [SubscriptionController::class, 'index'])->middleware('permission:subscriptions.view');
    Route::post('subscription-gifts/preview', [SubscriptionGiftController::class, 'preview'])->middleware('permission:subscriptions.gift');
    Route::post('subscription-gifts', [SubscriptionGiftController::class, 'store'])->middleware('permission:subscriptions.gift');
});
