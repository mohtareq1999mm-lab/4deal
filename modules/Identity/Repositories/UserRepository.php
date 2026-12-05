<?php

namespace Modules\Identity\Repositories;

use Modules\Identity\Models\User;

interface UserRepository
{
    public function emailTaken(string $email): bool;

    public function mobileTaken(string $mobile, int $exceptUserId): bool;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(User $user, array $attributes): User;
}
