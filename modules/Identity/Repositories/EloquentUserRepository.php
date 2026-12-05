<?php

namespace Modules\Identity\Repositories;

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

    public function emailTaken(string $email): bool
    {
        return User::where('email', $email)->exists();
    }

    public function mobileTaken(string $mobile, int $exceptUserId): bool
    {
        return User::where('mobile', $mobile)->whereKeyNot($exceptUserId)->exists();
    }

    public function update(User $user, array $attributes): User
    {
        $user->forceFill($attributes)->save();

        return $user;
    }
}
