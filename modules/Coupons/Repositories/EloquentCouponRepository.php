<?php

namespace Modules\Coupons\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Modules\Coupons\Enums\CouponStatus;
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
        $column = $groupBy === 'batch' ? 'coupons.coupon_batch_id' : 'coupon_batches.partner_id';

        $rows = $this->withCounts($this->filtered(null, null))
            ->whereIn($column, $ids)
            ->groupBy($column)
            ->addSelect(DB::raw("$column as group_id"))
            ->get();
        $counts = array_fill_keys($ids, $this->countsOf(null));
        foreach ($rows as $row) {
            $counts[(int) $row->getAttribute('group_id')] = $this->countsOf($row);
        }

        return $counts;
    }

    public function paginateFiltered(int $perPage, ?int $partnerId, ?int $batchId, ?CouponStatus $status): LengthAwarePaginator
    {
        $query = $this->filtered($partnerId, $batchId)->select('coupons.*')->with(['batch.partner', 'uses']);

        if ($status !== null) {
            $query->whereRaw('('.$this->statusConditions()[$status->value].')');
        }

        return $query->orderByDesc('coupons.id')->paginate($perPage);
    }

    public function countsForFilter(?int $partnerId, ?int $batchId): array
    {
        return $this->countsOf($this->withCounts($this->filtered($partnerId, $batchId))->first());
    }

    public function findWithDetail(int $id): Coupon
    {
        return Coupon::query()->with(['batch.partner', 'uses' => fn ($uses) => $uses->with('user')->orderBy('id')])->findOrFail($id);
    }

    /**
     * @param  Builder<Coupon>  $query
     * @return Builder<Coupon>
     */
    private function withCounts(Builder $query): Builder
    {
        $select = [];
        foreach ($this->statusConditions() as $status => $condition) {
            $select[] = "sum($condition) as $status";
        }

        return $query->selectRaw(implode(', ', $select));
    }

    /**
     * @return Builder<Coupon>
     */
    private function filtered(?int $partnerId, ?int $batchId): Builder
    {
        return Coupon::query()
            ->join('coupon_batches', 'coupon_batches.id', '=', 'coupons.coupon_batch_id')
            ->when($partnerId !== null, fn (Builder $query) => $query->where('coupon_batches.partner_id', $partnerId))
            ->when($batchId !== null, fn (Builder $query) => $query->where('coupons.coupon_batch_id', $batchId));
    }

    /**
     * @return array{unused: int, reserved: int, used: int, expired: int, disabled: int}
     */
    private function countsOf(?Model $row): array
    {
        return [
            'unused' => (int) $row?->getAttribute('unused'),
            'reserved' => (int) $row?->getAttribute('reserved'),
            'used' => (int) $row?->getAttribute('used'),
            'expired' => (int) $row?->getAttribute('expired'),
            'disabled' => (int) $row?->getAttribute('disabled'),
        ];
    }

    /**
     * The status of a coupon as SQL on `coupons` joined to `coupon_batches` (D12, first match wins: used, reserved,
     * disabled, expired, unused). Keep in step with `Coupon::status()`.
     *
     * @return array<string, string>
     */
    private function statusConditions(): array
    {
        $now = Carbon::now()->utc()->format('Y-m-d H:i:s');
        $uses = fn (string $state): string => "exists (select 1 from coupon_uses where coupon_uses.coupon_id = coupons.id and coupon_uses.state = '$state')";
        $used = $uses('confirmed');
        $open = "not $used and not {$uses('reserved')}";
        $enabled = 'coupons.is_disabled = 0 and coupon_batches.is_disabled = 0';

        return [
            'used' => $used,
            'reserved' => "(not $used and {$uses('reserved')})",
            'disabled' => "$open and not ($enabled)",
            'expired' => "$open and $enabled and coupon_batches.ends_at < '$now'",
            'unused' => "$open and $enabled and coupon_batches.ends_at >= '$now'",
        ];
    }
}
