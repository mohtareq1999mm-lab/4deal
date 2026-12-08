<?php

namespace Modules\Identity\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Admin\Models\Admin;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;

class EloquentUserRepository implements UserRepository
{
    public function findActiveByEmail(string $email): ?User
    {
        return User::where('email', $email)->where('status', UserStatus::Active)->first();
    }

    public function updatePassword(User $user, string $password): void
    {
        $user->forceFill(['password' => $password])->save();
    }

    public function paginate(?string $search, ?UserStatus $status, int $perPage): LengthAwarePaginator
    {
        $term = $search === null ? null : addcslashes($search, '\\%_');

        return User::query()
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($term !== null && $term !== '', fn ($query) => $query->where(
                fn ($inner) => $inner->where('email', 'like', "%{$term}%")->orWhere('mobile', 'like', "%{$term}%"),
            ))
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function findForUpdate(int $id): User
    {
        return User::query()->lockForUpdate()->findOrFail($id);
    }

    public function find(int $id): User
    {
        return User::query()->findOrFail($id);
    }

    public function setStatus(User $user, UserStatus $status): User
    {
        $user->forceFill(['status' => $status])->save();

        return $user;
    }

    public function findByGoogleSub(string $googleSub): ?User
    {
        return User::where('google_sub', $googleSub)->first();
    }

    public function findByEmail(string $email): ?User
    {
        return User::where('email', $email)->first();
    }

    public function adminExistsWithEmail(string $email): bool
    {
        return Admin::where('email', $email)->exists();
    }

    public function create(array $attributes): User
    {
        $user = (new User)->forceFill($attributes);
        $user->save();

        return $user;
    }

    public function hasAreaId(int $locationId): bool
    {
        return User::where('area_id', $locationId)->exists();
    }

    public function emailTaken(string $email): bool
    {
        return User::where('email', $email)->exists();
    }

    public function mobileTaken(string $mobile, ?int $exceptUserId = null): bool
    {
        return User::where('mobile', $mobile)->when($exceptUserId !== null, fn ($query) => $query->whereKeyNot($exceptUserId))->exists();
    }

    public function findByMobile(string $mobile): ?User
    {
        return User::where('mobile', $mobile)->first();
    }

    public function findLivePendingByEmail(string $email): ?User
    {
        return User::where('email', $email)->where('status', UserStatus::Pending)
            ->where('pending_expires_at', '>', now())->first();
    }

    public function deleteExpiredPendingUsing(string $email, string $mobile): void
    {
        // Delete by id: a range delete would take gap locks and make parallel registrations deadlock.
        $expired = User::where('status', UserStatus::Pending)->where('pending_expires_at', '<', now())
            ->where(fn ($query) => $query->where('email', $email)->orWhere('mobile', $mobile))
            ->pluck('id');
        User::whereKey($expired)->delete();
    }

    public function chunkExpiredPending(int $size, callable $callback): void
    {
        User::where('status', UserStatus::Pending)->where('pending_expires_at', '<', now())
            ->chunkById($size, $callback);
    }

    public function deleteMany(array $ids): void
    {
        User::whereKey($ids)->delete();
    }

    public function update(User $user, array $attributes): User
    {
        $user->forceFill($attributes)->save();

        return $user;
    }
}
