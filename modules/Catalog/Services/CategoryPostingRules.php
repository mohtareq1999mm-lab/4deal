<?php

namespace Modules\Catalog\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Repositories\CategoryRepository;

/**
 * The posting checks Epic 3 and Epic 4 call (PLAN D25, D44). Both refuse with 422 `catalog.category_not_postable`.
 *
 * They take the category id and load the row with a lock themselves, so a category hidden a moment earlier is not
 * posted into. Call them inside the ad-write transaction: the lock lasts until it ends. An unknown id is a 422
 * `validation.failed` on `category_id`.
 */
class CategoryPostingRules
{
    public function __construct(private CategoryRepository $categories) {}

    /**
     * For a new ad, moving an ad in, and renewing or republishing an expired ad: a visible leaf subcategory.
     *
     * @throws ValidationException
     * @throws ApiException
     */
    public function assertCanReceiveNewAd(int $categoryId): Category
    {
        $category = $this->assertCanKeepAd($categoryId);

        if ($category->hidden_at !== null || $this->categories->hasHiddenAncestor($category)) {
            throw new ApiException(ErrorCode::CatalogCategoryNotPostable);
        }

        return $category;
    }

    /**
     * For a free ad: `assertCanReceiveNewAd`, and the category must not be restricted, nor sit under a restricted one (PLAN D5, D10).
     * Call it for a new ad and a replacement, never for a free renew, a normal resubmit or an Admin move. The subscription
     * unlock (a package that lists the category) is added here by the subscription ticket.
     *
     * @throws ValidationException
     * @throws ApiException
     */
    public function assertCanReceiveFreeAd(int $categoryId): Category
    {
        $category = $this->assertCanReceiveNewAd($categoryId);

        if ($this->categories->isRestricted($category)) {
            throw new ApiException(ErrorCode::CatalogCategoryNotPostable);
        }

        return $category;
    }

    /**
     * For editing, pausing, resuming, resubmitting and approving an ad already there: a leaf subcategory, hidden allowed.
     *
     * @throws ValidationException
     * @throws ApiException
     */
    public function assertCanKeepAd(int $categoryId): Category
    {
        $category = $this->categories->findForUpdate($categoryId)
            ?? throw ValidationException::withMessages(['category_id' => [__('validation.exists', ['attribute' => 'category id'])]]);

        if ($category->parent_id === null || $this->categories->hasChildren($category)) {
            throw new ApiException(ErrorCode::CatalogCategoryNotPostable);
        }

        return $category;
    }
}
