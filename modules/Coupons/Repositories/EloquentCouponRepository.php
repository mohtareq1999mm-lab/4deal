<?php

namespace Modules\Coupons\Repositories;

use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;
use Modules\Coupons\Models\Coupon;
use Modules\Coupons\Models\CouponBatch;

class EloquentCouponRepository implements CouponRepository
{
    public function existingCodes(array $codes): array
    {
        return Coupon::query()->whereIn('code', $codes)->pluck('code')->all();
    }

    public function insertForBatch(CouponBatch $batch, array $codes): void
    {
        $now = now();

        foreach (array_chunk($codes, 1000) as $chunk) {
            Coupon::query()->insert(array_map(
                fn (string $code): array => ['coupon_batch_id' => $batch->id, 'code' => $code, 'is_disabled' => false, 'created_at' => $now, 'updated_at' => $now],
                $chunk,
            ));
        }
    }

    public function findForUpdate(int $id): ?Coupon
    {
        return Coupon::query()->lockForUpdate()->find($id);
    }

    public function disable(Coupon $coupon): Coupon
    {
        $coupon->forceFill(['is_disabled' => true])->save();

        return $coupon;
    }

    public function streamForBatch(CouponBatch $batch): LazyCollection
    {
        return Coupon::query()->where('coupon_batch_id', $batch->id)->orderBy('id')->lazyById(1000)
            ->each(fn (Coupon $coupon) => $coupon->setRelation('batch', $batch));
    }

    public function countsByStatus(string $groupBy, array $ids): array
    {
        $now = Carbon::now()->utc()->format('Y-m-d H:i:s');
        $column = $groupBy === 'batch' ? 'coupons.coupon_batch_id' : 'coupon_batches.partner_id';
        $off = 'coupons.is_disabled = 0 and coupon_batches.is_disabled = 0';

        $rows = Coupon::query()
            ->join('coupon_batches', 'coupon_batches.id', '=', 'coupons.coupon_batch_id')
            ->whereIn($column, $ids)
            ->groupBy($column)
            ->selectRaw("$column as group_id, sum($off and coupon_batches.ends_at >= ?) as unused, sum($off and coupon_batches.ends_at < ?) as expired, sum(not ($off)) as disabled", [$now, $now])
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row->getAttribute('group_id')] = [
                'unused' => (int) $row->getAttribute('unused'),
                'reserved' => 0,
                'used' => 0,
                'expired' => (int) $row->getAttribute('expired'),
                'disabled' => (int) $row->getAttribute('disabled'),
            ];
        }

        return $counts;
    }
}
