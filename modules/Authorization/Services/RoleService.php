<?php

namespace Modules\Authorization\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Admin\Repositories\AdminRepository;
use Modules\Audit\Actions\AuditLogger;
use Modules\Authorization\Actions\EnsureActorHoldsPermissions;
use Modules\Authorization\Repositories\RoleRepository;
use Spatie\Permission\Models\Role;

/**
 * Roles, their permissions and the roles of an Admin. Every change is audited in the same transaction.
 */
class RoleService
{
    public const SUPER_ADMIN = 'super-admin';

    public function __construct(
        private RoleRepository $roles,
        private AdminRepository $admins,
        private AuditLogger $audit,
        private EnsureActorHoldsPermissions $ensureHolds,
    ) {}

    /**
     * @return LengthAwarePaginator<int, Role>
     */
    public function list(int $perPage): LengthAwarePaginator
    {
        return $this->roles->paginate($perPage);
    }

    public function details(Role $role): Role
    {
        return $this->roles->withPermissions($role);
    }

    public function create(Admin $actor, string $name): Role
    {
        $role = DB::transaction(function () use ($actor, $name): Role {
            $role = $this->roles->create($name);
            $this->audit->log('role.created', $role, new: ['name' => $name], actor: $actor);

            return $role;
        });

        return $this->roles->withPermissions($role);
    }

    public function rename(Admin $actor, Role $role, string $name): Role
    {
        $this->ensureNotLocked($role);

        $role = DB::transaction(function () use ($actor, $role, $name): Role {
            $old = $role->name;
            $this->roles->rename($role, $name);
            $this->audit->log('role.updated', $role, ['name' => $old], ['name' => $name], actor: $actor);

            return $role;
        });

        return $this->roles->withPermissions($role);
    }

    public function delete(Admin $actor, Role $role): void
    {
        $this->ensureNotLocked($role);

        DB::transaction(function () use ($actor, $role): void {
            $assigned = $this->roles->assignedAdminCount($role);
            $this->audit->log('role.deleted', $role, ['name' => $role->name, 'admins' => $assigned], actor: $actor);
            $this->roles->delete($role);
        });
    }

    /**
     * @param  array<int, string>  $permissions
     */
    public function setPermissions(Admin $actor, Role $role, array $permissions): Role
    {
        $this->ensureNotLocked($role);

        $old = $this->roles->permissionNames($role);
        $this->ensureHolds->handle($actor, array_diff($permissions, $old));

        return DB::transaction(function () use ($actor, $role, $permissions, $old): Role {
            $role = $this->roles->syncPermissions($role, $permissions);
            $this->audit->log('role.permissions_changed', $role, ['permissions' => $old], ['permissions' => $permissions], actor: $actor);

            return $role;
        });
    }

    /**
     * An Admin cannot edit their own roles and cannot grant what they do not hold.
     *
     * @param  array<int, int>  $roleIds
     */
    public function setAdminRoles(Admin $actor, Admin $target, array $roleIds): Admin
    {
        if ($actor->is($target)) {
            throw new ApiException(ErrorCode::CannotEditOwnRoles);
        }

        $roles = $this->roles->findManyByIds($roleIds);
        $this->ensureHolds->handle($actor, $roles->flatMap(fn (Role $role) => $this->roles->permissionNames($role)));

        return DB::transaction(function () use ($actor, $target, $roles): Admin {
            $old = $this->admins->roleNames($target);

            if (in_array(self::SUPER_ADMIN, $old, true)
                && ! $roles->contains('name', self::SUPER_ADMIN)
                && $this->admins->lockCountWithRole(self::SUPER_ADMIN) <= 1) {
                throw new ApiException(ErrorCode::LastSuperAdmin);
            }

            $this->admins->syncRoles($target, $roles);
            $this->audit->log('admin.roles_changed', $target, ['roles' => $old], ['roles' => $roles->pluck('name')->all()], actor: $actor);

            return $this->admins->withRoles($target);
        });
    }

    private function ensureNotLocked(Role $role): void
    {
        if ($role->name === self::SUPER_ADMIN) {
            throw new ApiException(ErrorCode::RoleLocked);
        }
    }
}
