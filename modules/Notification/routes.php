<?php

use Illuminate\Support\Facades\Route;
use Modules\Notification\Http\NotificationController;

// The group is prefixed `api/v1` by NotificationServiceProvider.
Route::middleware(['auth:api', 'account.active:api'])->prefix('me/notifications')->group(function (): void {
    Route::get('/', [NotificationController::class, 'index']);
    Route::get('unread-count', [NotificationController::class, 'unreadCount']);
    Route::post('read-all', [NotificationController::class, 'readAll']);
    Route::post('{notification}/read', [NotificationController::class, 'read']);
});

// D20: the same actions for the signed-in Admin. No permission: the Admin only ever sees their own rows.
Route::middleware(['auth:admin', 'account.active:admin', 'admin.password_changed'])->prefix('admin/notifications')->group(function (): void {
    Route::get('/', [NotificationController::class, 'index']);
    Route::get('unread-count', [NotificationController::class, 'unreadCount']);
    Route::post('read-all', [NotificationController::class, 'readAll']);
    Route::post('{notification}/read', [NotificationController::class, 'read']);
});
