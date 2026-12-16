<?php

namespace Modules\Payments\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Payments\Enums\PaymentRequestStatus;
use Modules\Payments\Models\PaymentRequest;

class EloquentPaymentRequestRepository implements PaymentRequestRepository
{
    public function create(array $attributes): PaymentRequest
    {
        return PaymentRequest::create($attributes);
    }

    public function paginateForUser(int $userId, int $perPage): LengthAwarePaginator
    {
        return PaymentRequest::query()->where('user_id', $userId)->orderByDesc('id')->paginate($perPage);
    }

    public function findOwned(int $userId, int $id): ?PaymentRequest
    {
        return PaymentRequest::query()->where('user_id', $userId)->find($id);
    }

    public function findOwnedForUpdate(int $userId, int $id): ?PaymentRequest
    {
        return PaymentRequest::query()->where('user_id', $userId)->lockForUpdate()->find($id);
    }

    public function hasPending(int $userId, int $packageId): bool
    {
        return PaymentRequest::query()->where('user_id', $userId)->where('package_id', $packageId)->where('status', PaymentRequestStatus::Pending)->exists();
    }

    public function update(PaymentRequest $request, array $attributes): PaymentRequest
    {
        $request->update($attributes);

        return $request;
    }
}
