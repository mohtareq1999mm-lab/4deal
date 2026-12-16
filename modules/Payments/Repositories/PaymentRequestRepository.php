<?php

namespace Modules\Payments\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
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
