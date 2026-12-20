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

/**
 * Keyword search and the category page for visitors (Epic 7 D6, D21).
 */
class PublicAdSearchService
{
    public function __construct(private PublicAdSearchRepository $search, private PublicAdFilters $filters) {}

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

        try {
            return $this->search->search(SearchTextNormalizer::normalize(trim((string) $word)), $page, $perPage, $filters, $sort);
        } catch (ExceptionInterface $exception) {
            report($exception);

            throw new ApiException(ErrorCode::SearchUnavailable);
        }
    }
}
