<?php

namespace Modules\Authorization\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Authorization\Actions\SaveRole;
use Modules\Authorization\Actions\SetAdminRoles;
use Modules\Authorization\Actions\SetRolePermissions;
use Modules\Authorization\Http\Requests\RoleRequest;
use Modules\Authorization\Http\Requests\SetAdminRolesRequest;
use Modules\Authorization\Http\Requests\SetRolePermissionsRequest;
use Modules\Authorization\Http\Resources\RoleResource;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $roles = Role::query()->where('guard_name', 'admin')->with('permissions')->orderBy('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::success(
            RoleResource::collection($roles->getCollection())->resolve(),
            ['page' => $roles->currentPage(), 'per_page' => $roles->perPage(), 'total' => $roles->total(), 'last_page' => $roles->lastPage()],
        );
    }

    public function show(Role $role): JsonResponse
    {
        return ApiResponse::success(new RoleResource($role->load('permissions')));
    }

    public function store(RoleRequest $request, SaveRole $roles): JsonResponse
    {
        $role = $roles->create($this->admin($request), $request->validated('name'));

        return ApiResponse::success(new RoleResource($role->load('permissions')), status: 201);
    }

    public function update(RoleRequest $request, Role $role, SaveRole $roles): JsonResponse
    {
        return ApiResponse::success(new RoleResource($roles->rename($this->admin($request), $role, $request->validated('name'))->load('permissions')));
    }

    public function destroy(Request $request, Role $role, SaveRole $roles): JsonResponse
    {
        $roles->delete($this->admin($request), $role);

        return ApiResponse::noContent();
    }

    public function setPermissions(SetRolePermissionsRequest $request, Role $role, SetRolePermissions $action): JsonResponse
    {
        return ApiResponse::success(new RoleResource($action->handle($this->admin($request), $role, $request->validated('permissions'))));
    }

    public function setAdminRoles(SetAdminRolesRequest $request, Admin $admin, SetAdminRoles $action): JsonResponse
    {
        $admin = $action->handle($this->admin($request), $admin, array_map('intval', $request->validated('roles')));

        return ApiResponse::success(['id' => $admin->id, 'roles' => $admin->roles->pluck('name')->all()]);
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user('admin');
    }
}
