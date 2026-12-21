<?php

use Illuminate\Support\Facades\Route;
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
