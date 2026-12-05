<?php

namespace Modules\Authorization\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Authorization\PermissionRegistry;

class PermissionController extends Controller
{
    public function index(PermissionRegistry $registry): JsonResponse
    {
        return ApiResponse::success(array_map(
            fn (string $name) => ['name' => $name, 'display_name' => trans("authorization::permissions.$name", [], 'ar')],
            $registry->all(),
        ));
    }

    public function mine(Request $request): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user('admin');

        return ApiResponse::success(['permissions' => $admin->getAllPermissions()->pluck('name')->values()->all()]);
    }
}
