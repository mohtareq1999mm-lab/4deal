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

    /**
     * List all permissions
     *
     * The catalogue of every permission the modules define, with Arabic labels. Needs `roles.manage`.
     */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->permissions->catalogue());
    }

    /**
     * My permissions
     *
     * The permission names the signed-in Admin holds, through roles. Needs no permission.
     */
    public function mine(Request $request): JsonResponse
    {
        return ApiResponse::success(['permissions' => $this->permissions->heldBy($request->user('admin'))]);
    }
}
