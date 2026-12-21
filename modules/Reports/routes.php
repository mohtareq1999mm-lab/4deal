<?php

use Illuminate\Support\Facades\Route;
use Modules\Reports\Http\AdminReportController;
use Modules\Reports\Http\AdminReportReasonController;
use Modules\Reports\Http\ReportController;
use Modules\Reports\Http\ReportReasonController;

// The group is prefixed `api/v1` by ReportsServiceProvider.
Route::get('report-reasons', ReportReasonController::class);

Route::middleware(['auth:api', 'account.active:api'])->group(function (): void {
    Route::post('ads/{ad}/reports', [ReportController::class, 'store'])->whereNumber('ad')->middleware('throttle:reports');
});

Route::prefix('admin/report-reasons')->middleware(['auth:admin', 'account.active:admin', 'admin.password_changed', 'permission:report_reasons.manage'])->group(function (): void {
    Route::get('/', [AdminReportReasonController::class, 'index']);
    Route::post('/', [AdminReportReasonController::class, 'store']);
    Route::put('{reason}', [AdminReportReasonController::class, 'update'])->whereNumber('reason');
});

Route::prefix('admin/reports')->middleware(['auth:admin', 'account.active:admin', 'admin.password_changed', 'permission:reports.handle'])->group(function (): void {
    Route::get('/', [AdminReportController::class, 'index']);
    Route::post('{report}/dismiss', [AdminReportController::class, 'dismiss'])->whereNumber('report');
    // D18: suspending reuses E3-08, so it needs `ads.suspend` on top of the group's `reports.handle`.
    Route::post('{report}/suspend-ad', [AdminReportController::class, 'suspendAd'])->whereNumber('report')->middleware('permission:ads.suspend');
});
