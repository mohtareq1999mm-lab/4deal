<?php

use Illuminate\Support\Facades\Route;
use Modules\Audit\Http\AuditLogController;

Route::prefix('admin')->middleware(['auth:admin', 'account.active:admin'])->group(function (): void {
    Route::get('audit-logs', [AuditLogController::class, 'index'])->middleware('permission:audit.view');
});
