<?php

namespace Modules\Ads\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use App\Support\Search\SearchTextNormalizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Meilisearch\Exceptions\ExceptionInterface;
use Modules\Ads\Repositories\PublicAdSearchRepository;

/**
 * Keyword search and the category page for visitors (Epic 7 D6, D21).
 */
class PublicAdSearchService
{
    public function __construct(private PublicAdSearchRepository $search) {}

    /**
     * @return LengthAwarePaginator<int, covariant Model>
     *
     * @throws ApiException `search.unavailable` when the engine cannot answer
     */
    public function search(?string $word, int $page, int $perPage): LengthAwarePaginator
    {
        try {
            return $this->search->search(SearchTextNormalizer::normalize(trim((string) $word)), $page, $perPage);
        } catch (ExceptionInterface $exception) {
            report($exception);

            throw new ApiException(ErrorCode::SearchUnavailable);
        }
    }
}
