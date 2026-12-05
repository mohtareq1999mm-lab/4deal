<?php

namespace Modules\Identity\Repositories;

use Modules\Admin\Models\Admin;
use Modules\Identity\Models\User;

class EloquentUserRepository implements UserRepositoryInterface
{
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

    public function update(User $user, array $attributes): User
    {
        $user->forceFill($attributes)->save();

        return $user;
    }
}
