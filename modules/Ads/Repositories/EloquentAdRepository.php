<?php

namespace Modules\Ads\Repositories;

use Modules\Ads\Models\Ad;

class EloquentAdRepository implements AdRepository
{
    public function existsInCategory(int $categoryId): bool
    {
        return Ad::query()->where('category_id', $categoryId)->exists();
    }

    public function existsInLocation(int $locationId): bool
    {
        return Ad::query()->where('area_id', $locationId)->exists();
    }
}
