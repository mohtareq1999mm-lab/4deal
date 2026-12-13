<?php

namespace Modules\Identity\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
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

    public function hasAreaId(int $locationId): bool;

    public function emailTaken(string $email): bool;

    public function mobileTaken(string $mobile, ?int $exceptUserId = null): bool;

    public function findByMobile(string $mobile): ?User;

    /**
     * A pending account whose 48 hours have not passed.
     */
    public function findLivePendingByEmail(string $email): ?User;

    /**
     * Deletes expired pending accounts that use the email or the mobile number, so a new registration can take them.
     */
    public function deleteExpiredPendingUsing(string $email, string $mobile): void;

    /**
     * Calls $callback with each batch of expired pending accounts.
     *
     * @param  callable(Collection<int, User>): void  $callback
     */
    public function chunkExpiredPending(int $size, callable $callback): void;

    /**
     * @param  array<int, int>  $ids
     */
    public function deleteMany(array $ids): void;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): User;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(User $user, array $attributes): User;
}
