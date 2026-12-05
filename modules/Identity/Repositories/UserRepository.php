<?php

namespace Modules\Identity\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;

interface UserRepository
{
    public function findActiveByEmail(string $email): ?User;

    public function updatePassword(User $user, string $password): void;

    /**
     * Newest first; search matches part of the email or mobile number.
     *
     * @return LengthAwarePaginator<int, User>
     */
    public function paginate(?string $search, ?UserStatus $status, int $perPage): LengthAwarePaginator;

    /**
     * Locks the row for the rest of the transaction.
     */
    public function findForUpdate(int $id): User;

    public function find(int $id): User;

    public function setStatus(User $user, UserStatus $status): User;

    public function findByGoogleSub(string $googleSub): ?User;

    public function findByEmail(string $email): ?User;

    public function adminExistsWithEmail(string $email): bool;

    public function emailTaken(string $email): bool;

    public function mobileTaken(string $mobile, int $exceptUserId): bool;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): User;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(User $user, array $attributes): User;
}
