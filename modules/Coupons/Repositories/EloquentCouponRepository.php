<?php

namespace Modules\Coupons\Repositories;

use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;
use Modules\Coupons\Enums\CouponUseState;
use Modules\Coupons\Models\Coupon;
use Modules\Coupons\Models\CouponBatch;
use Modules\Coupons\Models\CouponUse;

class EloquentCouponRepository implements CouponRepository
{
    /** Reserved and confirmed uses count against the limits (D2). */
    private const HELD = ['reserved', 'confirmed'];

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

    public function findByCode(string $code): ?Coupon
    {
        return Coupon::query()->with('batch')->where('code', $code)->first();
    }

    public function findByCodeForUpdate(string $code): ?Coupon
    {
        $coupon = Coupon::query()->lockForUpdate()->where('code', $code)->first();

        return $coupon?->load('batch');
    }

    public function heldUseCount(Coupon $coupon, bool $lock = false): int
    {
        $query = CouponUse::query()->where('coupon_id', $coupon->id)->whereIn('state', self::HELD);

        return $lock ? $query->lockForUpdate()->count() : $query->count();
    }

    public function userHoldsUse(Coupon $coupon, int $userId): bool
    {
        return CouponUse::query()->where('coupon_id', $coupon->id)->where('user_id', $userId)->whereIn('state', self::HELD)->exists();
    }

    public function reserveUse(int $couponId, int $userId, int $paymentRequestId): void
    {
        CouponUse::query()->create([
            'coupon_id' => $couponId,
            'user_id' => $userId,
            'payment_request_id' => $paymentRequestId,
            'state' => CouponUseState::Reserved,
            'reserved_at' => now(),
        ]);
    }

    public function confirmUse(int $paymentRequestId): void
    {
        CouponUse::query()->where('payment_request_id', $paymentRequestId)->where('state', CouponUseState::Reserved)
            ->update(['state' => CouponUseState::Confirmed, 'confirmed_at' => now(), 'updated_at' => now()]);
    }

    public function releaseUse(int $paymentRequestId): void
    {
        CouponUse::query()->where('payment_request_id', $paymentRequestId)->where('state', CouponUseState::Reserved)
            ->update(['state' => CouponUseState::Released, 'released_at' => now(), 'updated_at' => now()]);
    }

    public function disable(Coupon $coupon): Coupon
    {
        $coupon->forceFill(['is_disabled' => true])->save();

        return $coupon;
    }

    public function streamForBatch(CouponBatch $batch): LazyCollection
    {
        return Coupon::query()->with('uses:id,coupon_id,state')->where('coupon_batch_id', $batch->id)->orderBy('id')->lazyById(1000)
            ->each(fn (Coupon $coupon) => $coupon->setRelation('batch', $batch));
    }

    public function countsByStatus(string $groupBy, array $ids): array
    {
        $now = Carbon::now()->utc()->format('Y-m-d H:i:s');
        $column = $groupBy === 'batch' ? 'coupons.coupon_batch_id' : 'coupon_batches.partner_id';
        // D12, first match wins: used, reserved, disabled, expired, unused.
        $uses = fn (string $state): string => "exists (select 1 from coupon_uses where coupon_uses.coupon_id = coupons.id and coupon_uses.state = '$state')";
        $used = $uses('confirmed');
        $reserved = "(not $used and {$uses('reserved')})";
        $open = "not $used and not {$uses('reserved')}";
        $enabled = 'coupons.is_disabled = 0 and coupon_batches.is_disabled = 0';

        $rows = Coupon::query()
            ->join('coupon_batches', 'coupon_batches.id', '=', 'coupons.coupon_batch_id')
            ->whereIn($column, $ids)
            ->groupBy($column)
            ->selectRaw(
                "$column as group_id, sum($used) as used, sum($reserved) as reserved, sum($open and not ($enabled)) as disabled, sum($open and $enabled and coupon_batches.ends_at < ?) as expired, sum($open and $enabled and coupon_batches.ends_at >= ?) as unused",
                [$now, $now],
            )
            ->get();
        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row->getAttribute('group_id')] = [
                'unused' => (int) $row->getAttribute('unused'),
                'reserved' => (int) $row->getAttribute('reserved'),
                'used' => (int) $row->getAttribute('used'),
                'expired' => (int) $row->getAttribute('expired'),
                'disabled' => (int) $row->getAttribute('disabled'),
            ];
        }

        return $counts;
    }
}
