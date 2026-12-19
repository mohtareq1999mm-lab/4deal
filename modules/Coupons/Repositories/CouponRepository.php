<?php

namespace Modules\Coupons\Repositories;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\LazyCollection;
use Modules\Coupons\Enums\CouponStatus;
use Modules\Coupons\Models\Coupon;
use Modules\Coupons\Models\CouponBatch;

interface CouponRepository
{
    /**
     * Which of these codes already exist on the platform.
     *
     * @param  list<string>  $codes
     * @return list<string>
     */
    public function existingCodes(array $codes): array;

    /**
     * @param  list<string>  $codes
     */
    public function insertForBatch(CouponBatch $batch, array $codes): void;

    /**
     * Finds the coupon and locks its row until the transaction ends; call it inside a transaction.
     */
    public function findForUpdate(int $id): ?Coupon;

    /**
     * The coupon with its batch, by its normalised code.
     */
    public function findByCode(string $code): ?Coupon;

    /**
     * Same, and locks the coupon row until the transaction ends; call it inside a transaction.
     */
    public function findByCodeForUpdate(string $code): ?Coupon;

    /**
     * Reserved and confirmed uses of the coupon. With `$lock` they are read with a lock, so a use committed by a rival
     * transaction after this one took its snapshot is still seen (D9).
     */
    public function heldUseCount(Coupon $coupon, bool $lock = false): int;

    /**
     * True when the User holds a reserved or confirmed use of the coupon (D2).
     */
    public function userHoldsUse(Coupon $coupon, int $userId): bool;

    public function reserveUse(int $couponId, int $userId, int $paymentRequestId): void;

    /**
     * Reserved to confirmed for this request; nothing happens when it has no reserved use.
     */
    public function confirmUse(int $paymentRequestId): void;

    /**
     * Reserved to released for this request; nothing happens when it has no reserved use.
     */
    public function releaseUse(int $paymentRequestId): void;

    public function disable(Coupon $coupon): Coupon;

    /**
     * Every coupon of the batch in id order, streamed, each with its batch loaded.
     *
     * @return LazyCollection<int, Coupon>
     */
    public function streamForBatch(CouponBatch $batch): LazyCollection;

    /**
     * Coupon counts by status (D12), grouped by batch or by partner, keyed by that id. A group without coupons gets zeros.
     *
     * @param  'batch'|'partner'  $groupBy
     * @param  list<int>  $ids
     * @return array<int, array{unused: int, reserved: int, used: int, expired: int, disabled: int}>
     */
    public function countsByStatus(string $groupBy, array $ids): array;

    /**
     * Newest first, each with its batch, partner and uses loaded; filtered by partner, batch and status (D12).
     *
     * @return LengthAwarePaginator<int, Coupon>
     */
    public function paginateFiltered(int $perPage, ?int $partnerId, ?int $batchId, ?CouponStatus $status): LengthAwarePaginator;

    /**
     * Coupon counts by status for the partner and batch filter, whatever the status filter.
     *
     * @return array{unused: int, reserved: int, used: int, expired: int, disabled: int}
     */
    public function countsForFilter(?int $partnerId, ?int $batchId): array;

    /**
     * The coupon with its batch, partner and every use with its User, oldest use first. 404 for an unknown id.
     */
    public function findWithDetail(int $id): Coupon;
}
