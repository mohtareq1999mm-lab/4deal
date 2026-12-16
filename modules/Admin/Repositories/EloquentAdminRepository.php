<?php

namespace Modules\Admin\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\Admin\Enums\AdminStatus;
use Modules\Admin\Models\Admin;
use Spatie\Permission\Models\Role;

class EloquentAdminRepository implements AdminRepository
{
    public function paginateWithRoles(int $perPage): LengthAwarePaginator
    {
        return Admin::query()->with('roles')->orderBy('id')->paginate($perPage);
    }

    public function find(int $id): ?Admin
    {
        return Admin::find($id);
    }

    public function findByEmail(string $email): ?Admin
    {
        return Admin::where('email', $email)->first();
    }

    public function exists(): bool
    {
        return Admin::query()->exists();
    }

    public function create(array $attributes): Admin
    {
        return Admin::create($attributes);
    }

    public function update(Admin $admin, array $attributes): Admin
    {
        $admin->update($attributes);

        return $admin;
    }

    public function syncRoles(Admin $admin, iterable $roles): void
    {
        $admin->syncRoles($roles);
    }

    public function assignRole(Admin $admin, Role $role): void
    {
        $admin->assignRole($role);
    }

    public function withRoles(Admin $admin): Admin
    {
        return $admin->load('roles');
    }

    public function roleNames(Admin $admin): array
    {
        return $admin->roles()->pluck('name')->all();
    }

    public function permissionNames(Admin $admin): array
    {
        return $admin->getAllPermissions()->pluck('name')->all();
    }

    public function lockActiveIdsWithRole(string $role): Collection
    {
        return Admin::role($role)->where('status', AdminStatus::Active)->lockForUpdate()->pluck('admins.id');
    }

    public function lockCountWithRole(string $role): int
    {
        return Admin::role($role)->lockForUpdate()->count();
    }

    public function activeWithRole(string $role): Collection
    {
        return Admin::role($role)->where('status', AdminStatus::Active)->get();
    }

    public function activeWithPermission(string $permission): Collection
    {
        $named = fn (Builder $query) => $query->where('name', $permission);

        return Admin::query()
            ->where('status', AdminStatus::Active)
            ->where(fn (Builder $query) => $query->whereHas('permissions', $named)->orWhereHas('roles.permissions', $named))
            ->get();
    }
}
