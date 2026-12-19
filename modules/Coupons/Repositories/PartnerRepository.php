<?php

namespace Modules\Coupons\Repositories;

use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Coupons\Models\Partner;

interface PartnerRepository
{
    /**
     * Every partner, hidden ones included, ordered by name then id.
     *
     * @return LengthAwarePaginator<int, Partner>
     */
    public function paginate(int $perPage): LengthAwarePaginator;

    /**
     * Finds the partner and locks its row until the transaction ends; call it inside a transaction.
     */
    public function findForUpdate(int $id): ?Partner;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Partner;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Partner $partner, array $attributes): Partner;
}
