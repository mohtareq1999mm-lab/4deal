<?php

namespace Modules\Ads\Support;

use Modules\Ads\Repositories\AdRepository;
use Modules\Catalog\Contracts\CategoryUsage;
use Modules\Catalog\Models\Category;

/**
 * A category has ads while any ad that is not soft-deleted sits in it, in every status (D30, D42).
 */
class AdCategoryUsage implements CategoryUsage
{
    public function __construct(private AdRepository $ads) {}

    public function hasAds(Category $category): bool
    {
        return $this->ads->existsInCategory($category->id);
    }
}
