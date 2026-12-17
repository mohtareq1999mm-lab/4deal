<?php

use Illuminate\Support\Facades\Route;
use Modules\Coupons\Http\PartnerController;

Route::prefix('admin/partners')->middleware(['auth:admin', 'account.active:admin', 'admin.password_changed'])->whereNumber('partner')->group(function (): void {
    Route::get('/', [PartnerController::class, 'index'])->middleware('permission:coupons.view');
    Route::get('{partner}', [PartnerController::class, 'show'])->middleware('permission:coupons.view');
    Route::post('/', [PartnerController::class, 'store'])->middleware('permission:coupons.manage');
    Route::put('{partner}', [PartnerController::class, 'update'])->middleware('permission:coupons.manage');
    Route::post('{partner}/hide', [PartnerController::class, 'hide'])->middleware('permission:coupons.manage');
    Route::post('{partner}/show', [PartnerController::class, 'unhide'])->middleware('permission:coupons.manage');
});
