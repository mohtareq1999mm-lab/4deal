<?php

namespace Modules\Payments\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Payments\Enums\PaymentRequestStatus;
use Modules\Payments\Models\PaymentRequest;

interface PaymentRequestRepository
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): PaymentRequest;

    /**
     * The user's requests, newest first.
     *
     * @return LengthAwarePaginator<int, PaymentRequest>
     */
    public function paginateForUser(int $userId, int $perPage): LengthAwarePaginator;

    public function find(int $id): ?PaymentRequest;

    /**
     * Finds the request and locks its row until the transaction ends; call it inside a transaction.
     */
    public function findForUpdate(int $id): ?PaymentRequest;

    /**
     * The review list. Filters: `status`, `package_id`, `method_id`, `user_id`, `from` and `to` (Cairo dates, Y-m-d).
     * Pending requests come oldest first, every other status newest first.
     *
     * @param  array{status: PaymentRequestStatus, package_id?: int|null, method_id?: string|null, user_id?: int|null, from?: string|null, to?: string|null}  $filters
     * @return LengthAwarePaginator<int, PaymentRequest>
     */
    public function paginateForReview(array $filters, int $perPage): LengthAwarePaginator;

    public function countPending(): int;

    public function findOwned(int $userId, int $id): ?PaymentRequest;

    /**
     * Finds the request of the user and locks its row until the transaction ends; call it inside a transaction.
     */
    public function findOwnedForUpdate(int $userId, int $id): ?PaymentRequest;

    public function hasPending(int $userId, int $packageId): bool;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(PaymentRequest $request, array $attributes): PaymentRequest;
}
