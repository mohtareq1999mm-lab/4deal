<?php

namespace Modules\Authorization\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\QueryParameter;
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

    /**
     * List roles
     *
     * Paginated roles with their permissions. Needs `roles.manage`.
     */
    #[QueryParameter('page', description: 'Page number, starting at 1.', type: 'integer', default: 1)]
    #[QueryParameter('per_page', description: 'Items per page, 1 to 100.', type: 'integer', default: 15)]
    public function index(Request $request): JsonResponse
    {
        $roles = $this->roles->list(ApiResponse::perPage($request));

        return ApiResponse::success(
            RoleResource::collection($roles->getCollection()),
            ['page' => $roles->currentPage(), 'per_page' => $roles->perPage(), 'total' => $roles->total(), 'last_page' => $roles->lastPage()],
        );
    }

    /**
     * Show a role
     *
     * One role with its permissions. Needs `roles.manage`.
     */
    public function show(Role $role): JsonResponse
    {
        return ApiResponse::success(new RoleResource($this->roles->details($role)));
    }

    /**
     * Create a role
     *
     * The role name must be Arabic. Needs `roles.manage`.
     *
     * @errors validation.arabic_required
     */
    public function store(RoleRequest $request): JsonResponse
    {
        return ApiResponse::success(new RoleResource($this->roles->create($this->admin($request), $request->validated('name'))), status: 201);
    }

    /**
     * Rename a role
     *
     * The new name must be Arabic. The super-admin role cannot be renamed. Needs `roles.manage`.
     *
     * @errors validation.arabic_required authz.role_locked
     */
    public function update(RoleRequest $request, Role $role): JsonResponse
    {
        return ApiResponse::success(new RoleResource($this->roles->rename($this->admin($request), $role, $request->validated('name'))));
    }

    /**
     * Delete a role
     *
     * The super-admin role cannot be deleted. Needs `roles.manage`.
     *
     * @errors authz.role_locked
     */
    public function destroy(Request $request, Role $role): JsonResponse
    {
        $this->roles->delete($this->admin($request), $role);

        return ApiResponse::message('role_deleted');
    }

    /**
     * Set the permissions of a role
     *
     * Replaces the role's permissions. You can grant only permissions you hold, and cannot edit the super-admin role. Needs `roles.manage`.
     *
     * @errors authz.cannot_grant_unheld_permission authz.role_locked
     */
    public function setPermissions(SetRolePermissionsRequest $request, Role $role): JsonResponse
    {
        return ApiResponse::success(new RoleResource($this->roles->setPermissions($this->admin($request), $role, $request->validated('permissions'))));
    }

    /**
     * Set the roles of an Admin
     *
     * Replaces the Admin's roles. You cannot edit your own roles, grant a role with a permission you do not hold, or remove the last Super Admin. Needs `admins.assign_roles`.
     *
     * @errors authz.cannot_edit_own_roles authz.cannot_grant_unheld_permission authz.last_super_admin
     */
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
