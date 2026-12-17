<?php

namespace Modules\Coupons\Repositories;

use Illuminate\Support\LazyCollection;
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

    public function disable(Coupon $coupon): Coupon;

    /**
     * Every coupon of the batch in id order, streamed, each with its batch loaded.
     *
     * @return LazyCollection<int, Coupon>
     */
    public function streamForBatch(CouponBatch $batch): LazyCollection;

    /**
     * Coupon counts by status (D12), grouped by batch or by partner, keyed by that id. A group without coupons is missing.
     * shortcut: reserved and used are 0 until coupon uses exist (#93).
     *
     * @param  'batch'|'partner'  $groupBy
     * @param  list<int>  $ids
     * @return array<int, array{unused: int, reserved: int, used: int, expired: int, disabled: int}>
     */
    public function countsByStatus(string $groupBy, array $ids): array;
}
