<?php

namespace Modules\Identity\Repositories;

use Modules\Identity\Models\User;

interface UserRepository
{
    public function findActiveByEmail(string $email): ?User;

    public function updatePassword(User $user, string $password): void;
}
