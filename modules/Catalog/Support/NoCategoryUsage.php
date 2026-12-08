<?php

namespace Modules\Catalog\Support;

use Modules\Catalog\Contracts\CategoryUsage;
use Modules\Catalog\Models\Category;

/**
 * Default CategoryUsage: ads do not exist yet. Epic 3 must replace this binding with a real check,
 * or a category with ads can get children.
 */
class NoCategoryUsage implements CategoryUsage
{
    public function hasAds(Category $category): bool
    {
        return false;
    }
}
