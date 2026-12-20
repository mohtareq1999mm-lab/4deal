<?php

use Illuminate\Support\Facades\Route;
use Modules\Settings\Http\HomeSectionController;
use Modules\Settings\Http\LegalDocumentController;
use Modules\Settings\Http\PublicSettingsController;
use Modules\Settings\Http\SettingsController;
use Modules\Settings\Http\StaticPageController;
use Modules\Settings\Models\StaticPage;

Route::get('settings/public', PublicSettingsController::class);
Route::get('home', [HomeSectionController::class, 'home']);
Route::get('pages/{key}', [StaticPageController::class, 'showPublished'])->whereIn('key', StaticPage::KEYS);
Route::get('legal-documents/{type}', [LegalDocumentController::class, 'showPublished'])->whereIn('type', ['terms', 'privacy']);

Route::prefix('admin')->middleware(['auth:admin', 'account.active:admin', 'admin.password_changed'])->group(function (): void {
    Route::get('settings', [SettingsController::class, 'index'])->middleware('permission:settings.view');
    Route::put('settings/{key}', [SettingsController::class, 'update'])->middleware('permission:settings.update|settings.update_payment_methods');
    Route::post('settings/invoice-signature', [SettingsController::class, 'uploadInvoiceSignature'])->middleware('permission:settings.update');

    Route::prefix('home')->middleware('permission:home.edit')->group(function (): void {
        Route::get('sections', [HomeSectionController::class, 'index']);
        Route::post('sections', [HomeSectionController::class, 'store']);
        Route::put('sections/order', [HomeSectionController::class, 'reorder']);
        Route::put('sections/{section}', [HomeSectionController::class, 'update'])->whereNumber('section');
        Route::delete('sections/{section}', [HomeSectionController::class, 'destroy'])->whereNumber('section');
        Route::post('banner-uploads', [HomeSectionController::class, 'bannerUpload']);
    });

    Route::prefix('pages')->group(function (): void {
        Route::get('/', [StaticPageController::class, 'index'])->middleware('permission:pages.edit|pages.publish');
        Route::get('{key}', [StaticPageController::class, 'show'])->whereIn('key', StaticPage::KEYS)->middleware('permission:pages.edit|pages.publish');
        Route::put('{key}/draft', [StaticPageController::class, 'saveDraft'])->whereIn('key', StaticPage::KEYS)->middleware('permission:pages.edit');
        Route::post('{key}/publish', [StaticPageController::class, 'publish'])->whereIn('key', StaticPage::KEYS)->middleware('permission:pages.publish');
    });

    Route::prefix('legal-documents/{type}')->whereIn('type', ['terms', 'privacy'])->group(function (): void {
        Route::get('/', [LegalDocumentController::class, 'show'])->middleware('permission:settings.view');
        Route::put('draft', [LegalDocumentController::class, 'saveDraft'])->middleware('permission:legal.edit');
        Route::post('publish', [LegalDocumentController::class, 'publish'])->middleware('permission:legal.publish');
    });
});
