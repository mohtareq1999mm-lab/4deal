<?php

namespace Modules\Ads\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use App\Support\Search\SearchTextNormalizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Meilisearch\Exceptions\ExceptionInterface;
use Modules\Ads\Repositories\PublicAdSearchRepository;
use Modules\Catalog\Services\CategoryTree;

/**
 * Keyword search and the category page for visitors (Epic 7 D6, D21).
 */
class PublicAdSearchService
{
    public function __construct(private PublicAdSearchRepository $search, private PublicAdFilters $filters, private CategoryTree $tree) {}

    /**
     * @param  array<array-key, mixed>  $fieldFilters  Field id to the value asked for.
     * @return LengthAwarePaginator<int, covariant Model>
     *
     * @throws ApiException `search.unavailable` when the engine cannot answer
     * @throws ValidationException a hidden or unknown category, area, field or option
     */
    public function search(?string $word, int $page, int $perPage, ?int $category = null, ?int $area = null, array $fieldFilters = [], ?string $sort = null): LengthAwarePaginator
    {
        $filters = $this->filters->expressions($category, $area, $fieldFilters);
        $query = SearchTextNormalizer::normalize(trim((string) $word));

        try {
            return $this->search->search($query, $page, $perPage, $filters, $this->categoryOrderOnlyForLeaf($sort, $query, $category));
        } catch (ExceptionInterface $exception) {
            report($exception);

            throw new ApiException(ErrorCode::SearchUnavailable);
        }
    }

    /**
     * The queue order (`sort=category`, also the default without a word) applies only on a leaf category's own page; any
     * other page that would use it is newest first (Epic 8 D7).
     */
    private function categoryOrderOnlyForLeaf(?string $sort, string $query, ?int $category): ?string
    {
        $usesCategoryOrder = $sort === 'category' || (in_array($sort, [null, 'relevance'], true) && $query === '');

        if (! $usesCategoryOrder) {
            return $sort;
        }

        $path = $category === null ? null : $this->tree->path($category);

        return $path !== null && ($path[array_key_last($path)]['can_hold_ads'] ?? false) ? 'category' : 'newest';
    }
}
