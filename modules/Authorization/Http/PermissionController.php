<?php

namespace Modules\Authorization\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Authorization\Services\PermissionService;

class PermissionController extends Controller
{
    public function __construct(private PermissionService $permissions) {}

    public function index(): JsonResponse
    {
        return ApiResponse::success($this->permissions->catalogue());
    }

    public function mine(Request $request): JsonResponse
    {
        return ApiResponse::success(['permissions' => $this->permissions->heldBy($request->user('admin'))]);
    }
}
