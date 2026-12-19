<?php

namespace Modules\Authorization\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Spatie\Permission\Models\Role;

/**
 * Roles and permissions of the admin guard.
 */
interface RoleRepository
{
    /**
     * @return LengthAwarePaginator<int, Role>
     */
    public function paginate(int $perPage): LengthAwarePaginator;

    /**
     * @param  array<int, int>  $ids
     * @return Collection<int, Role> With their permissions loaded.
     */
    public function findManyByIds(array $ids): Collection;

    public function create(string $name): Role;

    public function rename(Role $role, string $name): Role;

    public function delete(Role $role): void;

    public function assignedAdminCount(Role $role): int;

    /**
     * @return array<int, string>
     */
    public function permissionNames(Role $role): array;

    /**
     * @param  array<int, string>  $names
     */
    public function syncPermissions(Role $role, array $names): Role;

    public function withPermissions(Role $role): Role;

    /**
     * @return bool True when the permission did not exist before.
     */
    public function ensurePermission(string $name): bool;

    public function findOrCreate(string $name): Role;

    public function giveEveryPermission(Role $role): void;

    public function findByName(string $name): ?Role;

    /**
     * Adds the permissions to the ones the role already holds.
     *
     * @param  array<int, string>  $names
     */
    public function givePermissions(Role $role, array $names): void;
}
