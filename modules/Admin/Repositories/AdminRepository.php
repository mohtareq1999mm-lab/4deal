<?php

namespace Modules\Admin\Repositories;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\Admin\Models\Admin;
use Spatie\Permission\Models\Role;

interface AdminRepository
{
    /**
     * @return LengthAwarePaginator<int, Admin> Oldest first, roles loaded.
     */
    public function paginateWithRoles(int $perPage): LengthAwarePaginator;

    public function find(int $id): ?Admin;

    public function findByEmail(string $email): ?Admin;

    public function exists(): bool;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Admin;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Admin $admin, array $attributes): Admin;

    /**
     * @param  iterable<int, Role>  $roles
     */
    public function syncRoles(Admin $admin, iterable $roles): void;

    public function assignRole(Admin $admin, Role $role): void;

    public function withRoles(Admin $admin): Admin;

    /**
     * @return array<int, string>
     */
    public function roleNames(Admin $admin): array;

    /**
     * @return array<int, string>
     */
    public function permissionNames(Admin $admin): array;

    /**
     * Locks the active admins that hold the role until the transaction ends.
     *
     * @return Collection<int, int> Their ids.
     */
    public function lockActiveIdsWithRole(string $role): Collection;

    /**
     * Locks every admin that holds the role (any status) until the transaction ends.
     */
    public function lockCountWithRole(string $role): int;

    /**
     * @return Collection<int, Admin>
     */
    public function activeWithRole(string $role): Collection;

    /**
     * Active admins that hold the permission, directly or through a role.
     *
     * @return Collection<int, Admin>
     */
    public function activeWithPermission(string $permission): Collection;
}
