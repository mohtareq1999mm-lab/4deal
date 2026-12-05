<?php

use Illuminate\Support\Facades\Route;
use Modules\Settings\Http\PublicSettingsController;

// Settings routes. Public routes go here; admin routes use /admin with auth:admin.
Route::get('settings/public', PublicSettingsController::class);
