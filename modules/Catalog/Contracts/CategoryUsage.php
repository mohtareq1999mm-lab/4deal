<?php

namespace Modules\Catalog\Contracts;

use Modules\Catalog\Models\Category;

/**
 * Tells whether ads sit in a category. A category that holds ads cannot get children (ADR 0010).
 * The Ads module binds the implementation (AdCategoryUsage).
 */
interface CategoryUsage
{
    public function hasAds(Category $category): bool;
}
