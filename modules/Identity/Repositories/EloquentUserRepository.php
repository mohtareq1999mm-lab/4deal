<?php

namespace Modules\Identity\Repositories;

use Modules\Identity\Models\User;

class EloquentUserRepository implements UserRepository
{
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
