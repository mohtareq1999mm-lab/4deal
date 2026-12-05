<?php

namespace Modules\Authorization\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Spatie\Permission\Models\Role;

class SetRolePermissions
{
    public function __construct(
        private AuditLogger $audit,
        private SaveRole $roles,
        private EnsureActorHoldsPermissions $ensureHolds,
    ) {}

    /**
     * @param  list<string>  $permissions
     */
    public function handle(Admin $actor, Role $role, array $permissions): Role
    {
        $this->roles->ensureNotLocked($role);

        $old = $role->permissions->pluck('name')->all();
        $this->ensureHolds->handle($actor, array_diff($permissions, $old));

        return DB::transaction(function () use ($actor, $role, $permissions, $old): Role {
            $role->syncPermissions($permissions);
            $this->audit->log('role.permissions_changed', $role, ['permissions' => $old], ['permissions' => $permissions], actor: $actor);

            return $role->load('permissions');
        });
    }
}
