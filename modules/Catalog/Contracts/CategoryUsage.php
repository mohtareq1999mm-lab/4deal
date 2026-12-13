<?php

namespace Modules\Catalog\Contracts;

use Modules\Catalog\Models\Category;

/**
 * Tells whether ads sit in a category. A category that holds ads cannot get children (ADR 0010).
 * Epic 3 binds the real implementation; until then the default answers no.
 */
interface CategoryUsage
{
    public function hasAds(Category $category): bool;
}
