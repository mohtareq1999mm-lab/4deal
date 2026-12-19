<?php

namespace Modules\Authorization\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class EloquentRoleRepository implements RoleRepository
{
    private const GUARD = 'admin';

    public function paginate(int $perPage): LengthAwarePaginator
    {
        return Role::query()->where('guard_name', self::GUARD)->with('permissions')->orderBy('id')->paginate($perPage);
    }

    public function findManyByIds(array $ids): Collection
    {
        return Role::query()->where('guard_name', self::GUARD)->whereIn('id', $ids)->with('permissions')->get();
    }

    public function create(string $name): Role
    {
        return Role::query()->create(['name' => $name, 'guard_name' => self::GUARD]);
    }

    public function rename(Role $role, string $name): Role
    {
        $role->update(['name' => $name]);

        return $role;
    }

    public function delete(Role $role): void
    {
        $role->delete();
    }

    public function assignedAdminCount(Role $role): int
    {
        return DB::table(config('permission.table_names.model_has_roles'))->where('role_id', $role->id)->count();
    }

    public function permissionNames(Role $role): array
    {
        return $role->permissions->pluck('name')->all();
    }

    public function syncPermissions(Role $role, array $names): Role
    {
        $role->syncPermissions($names);

        return $this->withPermissions($role);
    }

    public function withPermissions(Role $role): Role
    {
        return $role->load('permissions');
    }

    public function ensurePermission(string $name): bool
    {
        return Permission::findOrCreate($name, self::GUARD)->wasRecentlyCreated;
    }

    public function findOrCreate(string $name): Role
    {
        return Role::query()->firstOrCreate(['name' => $name, 'guard_name' => self::GUARD]);
    }

    public function giveEveryPermission(Role $role): void
    {
        $role->syncPermissions(Permission::where('guard_name', self::GUARD)->get());
    }

    public function findByName(string $name): ?Role
    {
        return Role::query()->where('guard_name', self::GUARD)->where('name', $name)->first();
    }

    public function givePermissions(Role $role, array $names): void
    {
        $role->givePermissionTo($names);
    }
}
