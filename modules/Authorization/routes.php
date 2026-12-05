<?php

use Illuminate\Support\Facades\Route;
use Modules\Authorization\Http\PermissionController;
use Modules\Authorization\Http\RoleController;

Route::prefix('admin')->middleware(['auth:admin', 'account.active:admin'])->group(function (): void {
    Route::get('me/permissions', [PermissionController::class, 'mine']);

    Route::middleware(['admin.password_changed', 'permission:roles.manage'])->group(function (): void {
        Route::get('permissions', [PermissionController::class, 'index']);
        Route::get('roles', [RoleController::class, 'index']);
        Route::post('roles', [RoleController::class, 'store']);
        Route::get('roles/{role}', [RoleController::class, 'show']);
        Route::put('roles/{role}', [RoleController::class, 'update']);
        Route::delete('roles/{role}', [RoleController::class, 'destroy']);
        Route::put('roles/{role}/permissions', [RoleController::class, 'setPermissions']);
    });

    Route::put('admins/{admin}/roles', [RoleController::class, 'setAdminRoles'])->middleware(['admin.password_changed', 'permission:admins.assign_roles']);
});
