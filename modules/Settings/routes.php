<?php

use Illuminate\Support\Facades\Route;
use Modules\Settings\Http\LegalDocumentController;
use Modules\Settings\Http\PublicSettingsController;
use Modules\Settings\Http\SettingsController;

Route::get('settings/public', PublicSettingsController::class);
Route::get('legal-documents/{type}', [LegalDocumentController::class, 'showPublished'])->whereIn('type', ['terms', 'privacy']);

Route::prefix('admin')->middleware(['auth:admin', 'account.active:admin', 'admin.password_changed'])->group(function (): void {
    Route::get('settings', [SettingsController::class, 'index'])->middleware('permission:settings.view');
    Route::put('settings/{key}', [SettingsController::class, 'update'])->middleware('permission:settings.update|settings.update_payment_methods');
    Route::post('settings/invoice-signature', [SettingsController::class, 'uploadInvoiceSignature'])->middleware('permission:settings.update');

    Route::prefix('legal-documents/{type}')->whereIn('type', ['terms', 'privacy'])->group(function (): void {
        Route::get('/', [LegalDocumentController::class, 'show'])->middleware('permission:settings.view');
        Route::put('draft', [LegalDocumentController::class, 'saveDraft'])->middleware('permission:legal.edit');
        Route::post('publish', [LegalDocumentController::class, 'publish'])->middleware('permission:legal.publish');
    });
});
