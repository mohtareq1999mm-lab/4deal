<?php

namespace Modules\Admin\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Admin\Enums\AdminStatus;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Authorization\Actions\EnsureActorHoldsPermissions;
use Spatie\Permission\Models\Role;

/**
 * Creates an invited Admin with the chosen roles and emails the code.
 */
class InviteAdmin
{
    public function __construct(
        private AuditLogger $audit,
        private EnsureActorHoldsPermissions $ensureHolds,
        private SendInvitationCode $send,
    ) {}

    /**
     * @param  list<int>  $roleIds
     */
    public function handle(Admin $actor, string $email, string $name, array $roleIds): Admin
    {
        $roles = Role::query()->where('guard_name', 'admin')->whereIn('id', $roleIds)->with('permissions')->get();
        $this->ensureHolds->handle($actor, $roles->flatMap(fn (Role $role) => $role->permissions->pluck('name')));

        $admin = DB::transaction(function () use ($actor, $email, $name, $roles): Admin {
            $admin = Admin::create([
                'name' => $name, 'email' => $email, 'password' => Str::random(40),
                'status' => AdminStatus::Invited, 'invited_by' => $actor->id,
            ]);
            $admin->syncRoles($roles);
            $this->audit->log('admin.invited', $admin, new: ['email' => $email, 'name' => $name, 'roles' => $roles->pluck('name')->all()], actor: $actor);

            return $admin;
        });

        $this->send->handle($admin);

        return $admin;
    }
}
