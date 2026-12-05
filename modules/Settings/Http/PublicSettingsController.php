<?php

namespace Modules\Settings\Http;

use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Modules\Settings\Settings;

class PublicSettingsController
{
    /**
     * Public settings
     *
     * The settings the apps may read without signing in.
     */
    public function __invoke(Settings $settings): JsonResponse
    {
        return ApiResponse::success($settings->publicValues());
    }
}
