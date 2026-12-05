<?php

namespace Modules\Identity\Repositories;

use Modules\Identity\Models\User;

interface UserRepository
{
    public function findActiveByEmail(string $email): ?User;

    public function updatePassword(User $user, string $password): void;

    public function findByGoogleSub(string $googleSub): ?User;

    public function findByEmail(string $email): ?User;

    public function adminExistsWithEmail(string $email): bool;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): User;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(User $user, array $attributes): User;
}
