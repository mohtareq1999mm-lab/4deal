<?php

namespace Modules\Authorization\Services;

use Illuminate\Support\Facades\Log;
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
    /**
     * New permissions that a sync also gives to these roles when they already exist.
     *
     * @var array<string, list<string>>
     */
    private const DEFAULT_ROLE_PERMISSIONS = [
        'مسؤول مدفوعات' => ['coupons.view', 'coupons.manage'],
        'مدير محتوى' => ['home.edit', 'pages.edit', 'pages.publish'],
        'مراجع إعلانات' => ['reviews.moderate', 'reports.handle'],
    ];

    /**
     * Roles the last sync could not find (Epic 8 D24).
     *
     * @var list<string>
     */
    private array $skippedRoles = [];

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
        $this->skippedRoles = [];

        foreach ($this->registry->all() as $name) {
            if ($this->roles->ensurePermission($name)) {
                $created[] = $name;
            }
        }

        $role = $this->roles->findOrCreate(RoleService::SUPER_ADMIN);
        $this->roles->giveEveryPermission($role);
        $this->grantNewPermissionsToDefaultRoles($created);

        if ($created !== []) {
            $this->audit->log('permissions.synced', $role, new: ['permissions' => $created]);
        }

        return $created;
    }

    /**
     * @return list<string>
     */
    public function skippedRoles(): array
    {
        return $this->skippedRoles;
    }

    /**
     * Gives an existing role the new permissions it holds by default (Epic 6 D14). Only permissions created in this
     * sync are given, so a permission an Admin later removed from the role stays removed.
     *
     * @param  array<int, string>  $created
     */
    private function grantNewPermissionsToDefaultRoles(array $created): void
    {
        foreach (self::DEFAULT_ROLE_PERMISSIONS as $roleName => $permissions) {
            $new = array_values(array_intersect($permissions, $created));
            if ($new === []) {
                continue;
            }

            $role = $this->roles->findByName($roleName);

            if ($role === null) {
                $this->skippedRoles[] = $roleName;
                Log::warning('permissions:sync skipped the grant of '.implode(', ', $new)." because the role {$roleName} was not found.");

                continue;
            }

            $this->roles->givePermissions($role, $new);
        }
    }
}
