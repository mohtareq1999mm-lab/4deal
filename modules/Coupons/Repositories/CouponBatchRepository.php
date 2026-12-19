<?php

namespace Modules\Coupons\Repositories;

use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Coupons\Models\CouponBatch;

interface CouponBatchRepository
{
    /**
     * Newest first; optionally one partner's batches.
     *
     * @return LengthAwarePaginator<int, CouponBatch>
     */
    public function paginate(int $perPage, ?int $partnerId): LengthAwarePaginator;

    /**
     * Finds the batch and locks its row until the transaction ends; call it inside a transaction.
     */
    public function findForUpdate(int $id): ?CouponBatch;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): CouponBatch;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(CouponBatch $batch, array $attributes): CouponBatch;

    /**
     * How many batches each partner has, by partner id (partners without batches are missing).
     *
     * @param  list<int>  $partnerIds
     * @return array<int, int>
     */
    public function countByPartner(array $partnerIds): array;
}
