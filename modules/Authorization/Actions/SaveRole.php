<?php

namespace Modules\Authorization\Actions;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Spatie\Permission\Models\Role;

/**
 * Create, rename and delete roles. The super-admin role is locked.
 */
class SaveRole
{
    public const SUPER_ADMIN = 'super-admin';

    public function __construct(private AuditLogger $audit) {}

    public function create(Admin $actor, string $name): Role
    {
        return DB::transaction(function () use ($actor, $name): Role {
            $role = Role::query()->create(['name' => $name, 'guard_name' => 'admin']);
            $this->audit->log('role.created', $role, new: ['name' => $name], actor: $actor);

            return $role;
        });
    }

    public function rename(Admin $actor, Role $role, string $name): Role
    {
        $this->ensureNotLocked($role);

        return DB::transaction(function () use ($actor, $role, $name): Role {
            $old = $role->name;
            $role->update(['name' => $name]);
            $this->audit->log('role.updated', $role, ['name' => $old], ['name' => $name], actor: $actor);

            return $role;
        });
    }

    public function delete(Admin $actor, Role $role): void
    {
        $this->ensureNotLocked($role);

        DB::transaction(function () use ($actor, $role): void {
            $assigned = DB::table(config('permission.table_names.model_has_roles'))->where('role_id', $role->id)->count();
            $this->audit->log('role.deleted', $role, ['name' => $role->name, 'admins' => $assigned], actor: $actor);
            $role->delete();
        });
    }

    public function ensureNotLocked(Role $role): void
    {
        if ($role->name === self::SUPER_ADMIN) {
            throw new ApiException(ErrorCode::RoleLocked);
        }
    }
}
