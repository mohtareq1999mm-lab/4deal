<?php

namespace Modules\Ads\Repositories;

use App\Support\Search\SearchEngineClient;
use Illuminate\Pagination\LengthAwarePaginator;
use Meilisearch\Exceptions\ApiException;
use Modules\Ads\Models\Ad;

class MeilisearchPublicAdSearchRepository implements PublicAdSearchRepository
{
    /**
     * Engine sort rules (D8, D9). Ads without a price are last in both price sorts: the engine puts a missing value last.
     * Relevance with no word has nothing to rank by, so it lists the category page order. The service sends category only for a leaf category (Epic 8 D7).
     *
     * @return list<string>
     */
    private static function sortRules(string $sort, string $query): array
    {
        return match ($sort) {
            'relevance' => $query === '' ? ['placement_rank:asc', 'placement_order:asc', 'published_at:desc'] : [],
            'newest' => ['published_at:desc'],
            'price_asc' => ['price:asc', 'published_at:desc'],
            'price_desc' => ['price:desc', 'published_at:desc'],
            'featured' => ['is_featured:desc', 'published_at:desc'],
            'good_reviews' => ['good_review_count:desc', 'rating_average:desc', 'published_at:desc'],
            default => ['placement_rank:asc', 'placement_order:asc', 'published_at:desc'],
        };
    }

    /**
     * shortcut: Meilisearch counts at most 1000 hits (its default `maxTotalHits`), so a page past 1000 results is empty
     * and `meta.total` stops at 1000; raise `pagination.maxTotalHits` in the index settings when categories grow past that.
     */
    public function search(string $query, int $page, int $perPage, array $filters = [], ?string $sort = null): LengthAwarePaginator
    {
        $options = [
            'filter' => ['expires_at > '.now()->timestamp, ...$filters],
            'page' => $page,
            'hitsPerPage' => $perPage,
            'attributesToRetrieve' => ['id'],
        ];

        $sortRules = self::sortRules($sort ?? ($query === '' ? 'category' : 'relevance'), $query);

        if ($sortRules !== []) {
            $options['sort'] = $sortRules;
        }

        try {
            $result = SearchEngineClient::make()->index((new Ad)->searchableAs())->search($query, $options);
        } catch (ApiException $exception) {
            // Before the first `ads:reindex` the index does not exist yet: nothing is live, not an outage.
            if ($exception->errorCode !== 'index_not_found') {
                throw $exception;
            }

            return new LengthAwarePaginator([], 0, $perPage, $page);
        }

        $ids = array_map(fn (array $hit): int => (int) $hit['id'], $result->getHits());
        $ads = Ad::query()
            ->with(['media' => fn ($media) => $media->whereNull('category_field_id')->where('kind', 'image')])
            ->whereKey($ids)
            ->get()
            ->keyBy('id');

        return new LengthAwarePaginator(
            array_values(array_filter(array_map(fn (int $id): ?Ad => $ads->get($id), $ids))),
            (int) $result->getTotalHits(),
            $perPage,
            $page,
        );
    }
}
