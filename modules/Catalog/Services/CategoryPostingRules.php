<?php

namespace Modules\Catalog\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Repositories\CategoryRepository;

/**
 * The two posting checks Epic 3 calls (PLAN D25). Both refuse with 422 `catalog.category_not_postable`.
 *
 * They read the category the caller passes. Epic 3 must load it with a row lock inside the ad-write transaction,
 * so a category hidden a moment earlier is not posted into.
 */
class CategoryPostingRules
{
    public function __construct(private CategoryRepository $categories) {}

    /**
     * For a new ad, moving an ad in, and renewing or republishing an expired ad: a visible leaf subcategory.
     */
    public function assertCanReceiveNewAd(Category $category): void
    {
        $this->assertCanKeepAd($category);

        if ($category->hidden_at !== null || $this->categories->hasHiddenAncestor($category)) {
            throw new ApiException(ErrorCode::CatalogCategoryNotPostable);
        }
    }

    /**
     * For editing, pausing, resuming, resubmitting and approving an ad already there: a leaf subcategory, hidden allowed.
     */
    public function assertCanKeepAd(Category $category): void
    {
        if ($category->parent_id === null || $this->categories->hasChildren($category)) {
            throw new ApiException(ErrorCode::CatalogCategoryNotPostable);
        }
    }
}
