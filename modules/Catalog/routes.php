<?php

use Illuminate\Support\Facades\Route;
use Modules\Catalog\Http\CategoryController;
use Modules\Catalog\Http\CategoryFieldController;
use Modules\Catalog\Http\CategoryFormController;
use Modules\Catalog\Http\FieldTypeController;
use Modules\Catalog\Http\PublicCategoryController;

Route::get('categories', PublicCategoryController::class);
Route::get('categories/{category}', [PublicCategoryController::class, 'show'])->where('category', '\d+(-.*)?');
Route::get('categories/{category}/form', CategoryFormController::class);

Route::prefix('admin')->middleware(['auth:admin', 'account.active:admin', 'admin.password_changed'])->group(function (): void {
    Route::get('field-types', FieldTypeController::class)->middleware('permission:categories.manage');

    Route::prefix('categories')->middleware('permission:categories.manage')->group(function (): void {
        Route::get('/', [CategoryController::class, 'index']);
        Route::post('/', [CategoryController::class, 'store']);
        Route::put('reorder', [CategoryController::class, 'reorder']);
        Route::patch('{category}', [CategoryController::class, 'update']);
        Route::post('{category}/image', [CategoryController::class, 'image']);
        Route::post('{category}/move', [CategoryController::class, 'move']);
        Route::post('{category}/hide', [CategoryController::class, 'hide']);
        Route::post('{category}/show', [CategoryController::class, 'show']);
        Route::delete('{category}', [CategoryController::class, 'destroy']);

        Route::get('{category}/fields', [CategoryFieldController::class, 'index']);
        Route::post('{category}/fields', [CategoryFieldController::class, 'store']);
        Route::put('{category}/fields/reorder', [CategoryFieldController::class, 'reorder']);
    });

    Route::middleware('permission:categories.manage')->group(function (): void {
        Route::patch('category-fields/{field}', [CategoryFieldController::class, 'update']);
        Route::post('category-fields/{field}/hide', [CategoryFieldController::class, 'hide']);
        Route::post('category-fields/{field}/show', [CategoryFieldController::class, 'show']);
        Route::post('category-fields/{field}/options', [CategoryFieldController::class, 'storeOption']);
        Route::put('category-fields/{field}/options/reorder', [CategoryFieldController::class, 'reorderOptions']);
        Route::patch('category-field-options/{option}', [CategoryFieldController::class, 'updateOption']);
        Route::post('category-field-options/{option}/hide', [CategoryFieldController::class, 'hideOption']);
        Route::post('category-field-options/{option}/show', [CategoryFieldController::class, 'showOption']);
    });
});
