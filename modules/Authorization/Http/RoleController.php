<?php

namespace Modules\Authorization\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Authorization\Http\Requests\RoleRequest;
use Modules\Authorization\Http\Requests\SetAdminRolesRequest;
use Modules\Authorization\Http\Requests\SetRolePermissionsRequest;
use Modules\Authorization\Http\Resources\RoleResource;
use Modules\Authorization\Services\RoleService;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function __construct(private RoleService $roles) {}

    public function index(Request $request): JsonResponse
    {
        $roles = $this->roles->list(ApiResponse::perPage($request));

        return ApiResponse::success(
            RoleResource::collection($roles->getCollection())->resolve(),
            ['page' => $roles->currentPage(), 'per_page' => $roles->perPage(), 'total' => $roles->total(), 'last_page' => $roles->lastPage()],
        );
    }

    public function show(Role $role): JsonResponse
    {
        return ApiResponse::success(new RoleResource($this->roles->details($role)));
    }

    public function store(RoleRequest $request): JsonResponse
    {
        return ApiResponse::success(new RoleResource($this->roles->create($this->admin($request), $request->validated('name'))), status: 201);
    }

    public function update(RoleRequest $request, Role $role): JsonResponse
    {
        return ApiResponse::success(new RoleResource($this->roles->rename($this->admin($request), $role, $request->validated('name'))));
    }

    public function destroy(Request $request, Role $role): JsonResponse
    {
        $this->roles->delete($this->admin($request), $role);

        return ApiResponse::noContent();
    }

    public function setPermissions(SetRolePermissionsRequest $request, Role $role): JsonResponse
    {
        return ApiResponse::success(new RoleResource($this->roles->setPermissions($this->admin($request), $role, $request->validated('permissions'))));
    }

    public function setAdminRoles(SetAdminRolesRequest $request, Admin $admin): JsonResponse
    {
        $admin = $this->roles->setAdminRoles($this->admin($request), $admin, array_map('intval', $request->validated('roles')));

        return ApiResponse::success(['id' => $admin->id, 'roles' => $admin->roles->pluck('name')->all()]);
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user('admin');
    }
}
