<?php

use Illuminate\Support\Facades\Route;
use Modules\Coupons\Http\CouponBatchController;
use Modules\Coupons\Http\CouponCheckController;
use Modules\Coupons\Http\CouponController;
use Modules\Coupons\Http\PartnerController;

Route::prefix('admin/partners')->middleware(['auth:admin', 'account.active:admin', 'admin.password_changed'])->whereNumber('partner')->group(function (): void {
    Route::get('/', [PartnerController::class, 'index'])->middleware('permission:coupons.view');
    Route::get('{partner}', [PartnerController::class, 'show'])->middleware('permission:coupons.view');
    Route::post('/', [PartnerController::class, 'store'])->middleware('permission:coupons.manage');
    Route::put('{partner}', [PartnerController::class, 'update'])->middleware('permission:coupons.manage');
    Route::post('{partner}/hide', [PartnerController::class, 'hide'])->middleware('permission:coupons.manage');
    Route::post('{partner}/show', [PartnerController::class, 'unhide'])->middleware('permission:coupons.manage');
});

Route::prefix('admin/coupon-batches')->middleware(['auth:admin', 'account.active:admin', 'admin.password_changed'])->whereNumber('batch')->group(function (): void {
    Route::get('/', [CouponBatchController::class, 'index'])->middleware('permission:coupons.view');
    Route::get('{batch}', [CouponBatchController::class, 'show'])->middleware('permission:coupons.view');
    Route::post('/', [CouponBatchController::class, 'store'])->middleware('permission:coupons.manage');
    Route::put('{batch}', [CouponBatchController::class, 'update'])->middleware('permission:coupons.manage');
    Route::post('{batch}/disable', [CouponBatchController::class, 'disable'])->middleware('permission:coupons.manage');
    Route::get('{batch}/codes.csv', [CouponBatchController::class, 'codes'])->middleware('permission:coupons.manage');
});

Route::post('me/coupons/check', CouponCheckController::class)->middleware(['auth:api', 'account.active:api']);

Route::prefix('admin/coupons')->middleware(['auth:admin', 'account.active:admin', 'admin.password_changed', 'permission:coupons.view'])->group(function (): void {
    Route::get('/', [CouponController::class, 'index']);
    Route::get('{coupon}', [CouponController::class, 'show'])->whereNumber('coupon');
});

Route::post('admin/coupons/{coupon}/disable', [CouponController::class, 'disable'])
    ->middleware(['auth:admin', 'account.active:admin', 'admin.password_changed', 'permission:coupons.manage'])
    ->whereNumber('coupon');
