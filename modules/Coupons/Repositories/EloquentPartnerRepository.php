<?php

namespace Modules\Coupons\Repositories;

use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Coupons\Models\Partner;

class EloquentPartnerRepository implements PartnerRepository
{
    public function paginate(int $perPage): LengthAwarePaginator
    {
        return Partner::query()->orderBy('name')->orderBy('id')->paginate($perPage);
    }

    public function findForUpdate(int $id): ?Partner
    {
        return Partner::query()->lockForUpdate()->find($id);
    }

    public function create(array $attributes): Partner
    {
        return Partner::create($attributes);
    }

    public function update(Partner $partner, array $attributes): Partner
    {
        $partner->fill($attributes)->save();

        return $partner;
    }
}
