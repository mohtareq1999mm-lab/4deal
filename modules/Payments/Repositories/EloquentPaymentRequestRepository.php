<?php

namespace Modules\Payments\Repositories;

use App\Support\Time\BusinessTime;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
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

    public function find(int $id): ?PaymentRequest
    {
        return PaymentRequest::query()->with('user:id,name,email')->find($id);
    }

    public function findForUpdate(int $id): ?PaymentRequest
    {
        return PaymentRequest::query()->lockForUpdate()->find($id);
    }

    public function paginateForReview(array $filters, int $perPage): LengthAwarePaginator
    {
        $business = app(BusinessTime::class);
        $status = $filters['status'];

        return PaymentRequest::query()
            ->with('user:id,name,email')
            ->where('status', $status)
            ->when($filters['package_id'] ?? null, fn (Builder $query, int $id) => $query->where('package_id', $id))
            ->when($filters['method_id'] ?? null, fn (Builder $query, string $id) => $query->where('method_id', $id))
            ->when($filters['user_id'] ?? null, fn (Builder $query, int $id) => $query->where('user_id', $id))
            ->when($filters['from'] ?? null, fn (Builder $query, string $date) => $query->where('created_at', '>=', $business->fromCairoDate($date)[0]->utc()))
            ->when($filters['to'] ?? null, fn (Builder $query, string $date) => $query->where('created_at', '<=', $business->fromCairoDate($date)[1]->utc()))
            ->when(
                $status === PaymentRequestStatus::Pending,
                fn (Builder $query) => $query->orderBy('created_at')->orderBy('id'),
                fn (Builder $query) => $query->orderByDesc('created_at')->orderByDesc('id'),
            )
            ->paginate($perPage);
    }

    public function countPending(): int
    {
        return PaymentRequest::query()->where('status', PaymentRequestStatus::Pending)->count();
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
