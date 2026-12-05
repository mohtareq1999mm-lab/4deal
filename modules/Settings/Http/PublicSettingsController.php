<?php

namespace Modules\Settings\Http;

use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Modules\Settings\Settings;

class PublicSettingsController
{
    public function __invoke(Settings $settings): JsonResponse
    {
        return ApiResponse::success($settings->publicValues());
    }
}
