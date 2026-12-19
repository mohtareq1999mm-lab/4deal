<?php

namespace Modules\Coupons\Repositories;

use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Coupons\Models\CouponBatch;

class EloquentCouponBatchRepository implements CouponBatchRepository
{
    public function paginate(int $perPage, ?int $partnerId): LengthAwarePaginator
    {
        return CouponBatch::query()
            ->when($partnerId !== null, fn ($query) => $query->where('partner_id', $partnerId))
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function findForUpdate(int $id): ?CouponBatch
    {
        return CouponBatch::query()->lockForUpdate()->find($id);
    }

    public function create(array $attributes): CouponBatch
    {
        return CouponBatch::create($attributes);
    }

    public function update(CouponBatch $batch, array $attributes): CouponBatch
    {
        $batch->fill($attributes)->save();

        return $batch;
    }

    public function countByPartner(array $partnerIds): array
    {
        return CouponBatch::query()
            ->whereIn('partner_id', $partnerIds)
            ->groupBy('partner_id')
            ->selectRaw('partner_id, count(*) as total')
            ->pluck('total', 'partner_id')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();
    }
}
