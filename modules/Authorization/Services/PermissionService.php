<?php

namespace Modules\Authorization\Services;

use Modules\Admin\Models\Admin;
use Modules\Admin\Repositories\AdminRepository;
use Modules\Audit\Actions\AuditLogger;
use Modules\Authorization\PermissionRegistry;
use Modules\Authorization\Repositories\RoleRepository;

/**
 * The permission catalogue, the permissions an Admin holds, and the deploy-time sync.
 */
class PermissionService
{
    public function __construct(
        private PermissionRegistry $registry,
        private RoleRepository $roles,
        private AdminRepository $admins,
        private AuditLogger $audit,
    ) {}

    /**
     * @return array<int, array{name: string, display_name: string}>
     */
    public function catalogue(): array
    {
        return array_map(
            fn (string $name) => ['name' => $name, 'display_name' => trans("authorization::permissions.$name", [], 'ar')],
            $this->registry->all(),
        );
    }

    /**
     * @return array<int, string>
     */
    public function heldBy(Admin $admin): array
    {
        return array_values($this->admins->permissionNames($admin));
    }

    /**
     * Saves every module permission and gives all of them to the super-admin role. Runs inside the caller's transaction.
     *
     * @return array<int, string> The permissions that did not exist before.
     */
    public function sync(): array
    {
        $created = [];

        foreach ($this->registry->all() as $name) {
            if ($this->roles->ensurePermission($name)) {
                $created[] = $name;
            }
        }

        $role = $this->roles->findOrCreate(RoleService::SUPER_ADMIN);
        $this->roles->giveEveryPermission($role);

        if ($created !== []) {
            $this->audit->log('permissions.synced', $role, new: ['permissions' => $created]);
        }

        return $created;
    }
}
