<?php

namespace Modules\Ads\Repositories;

interface AdRepository
{
    /**
     * True when any ad that is not soft-deleted sits in the category (D30: every status counts).
     */
    public function existsInCategory(int $categoryId): bool;

    /**
     * True when any ad that is not soft-deleted has the location as its area (D43).
     */
    public function existsInLocation(int $locationId): bool;
}
