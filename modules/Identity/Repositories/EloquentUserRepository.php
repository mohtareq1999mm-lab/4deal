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
}
