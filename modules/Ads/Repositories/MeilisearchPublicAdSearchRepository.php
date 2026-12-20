<?php

namespace Modules\Ads\Repositories;

use App\Support\Search\SearchEngineClient;
use Illuminate\Pagination\LengthAwarePaginator;
use Meilisearch\Exceptions\ApiException;
use Modules\Ads\Models\Ad;

class MeilisearchPublicAdSearchRepository implements PublicAdSearchRepository
{
    /**
     * shortcut: Meilisearch counts at most 1000 hits (its default `maxTotalHits`), so a page past 1000 results is empty
     * and `meta.total` stops at 1000; raise `pagination.maxTotalHits` in the index settings when categories grow past that.
     */
    public function search(string $query, int $page, int $perPage, array $filters = []): LengthAwarePaginator
    {
        $options = [
            'filter' => ['expires_at > '.now()->timestamp, ...$filters],
            'page' => $page,
            'hitsPerPage' => $perPage,
            'attributesToRetrieve' => ['id'],
        ];

        if ($query === '') {
            $options['sort'] = ['placement_rank:asc', 'published_at:desc'];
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
