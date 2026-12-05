<?php

namespace Modules\Authorization\Actions;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Spatie\Permission\Models\Role;

class SetAdminRoles
{
    public function __construct(private AuditLogger $audit, private EnsureActorHoldsPermissions $ensureHolds) {}

    /**
     * @param  list<int>  $roleIds
     */
    public function handle(Admin $actor, Admin $target, array $roleIds): Admin
    {
        if ($actor->is($target)) {
            throw new ApiException(ErrorCode::CannotEditOwnRoles);
        }

        $roles = Role::query()->where('guard_name', 'admin')->whereIn('id', $roleIds)->with('permissions')->get();
        $this->ensureHolds->handle($actor, $roles->flatMap(fn (Role $role) => $role->permissions->pluck('name')));

        return DB::transaction(function () use ($actor, $target, $roles): Admin {
            $old = $target->roles()->pluck('name')->all();

            if (in_array(SaveRole::SUPER_ADMIN, $old, true)
                && ! $roles->contains('name', SaveRole::SUPER_ADMIN)
                && Admin::role(SaveRole::SUPER_ADMIN)->lockForUpdate()->count() <= 1) {
                throw new ApiException(ErrorCode::LastSuperAdmin);
            }

            $target->syncRoles($roles);
            $this->audit->log('admin.roles_changed', $target, ['roles' => $old], ['roles' => $roles->pluck('name')->all()], actor: $actor);

            return $target->load('roles');
        });
    }
}
