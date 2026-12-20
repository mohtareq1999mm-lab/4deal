<?php

namespace Modules\Ads\Repositories;

use Illuminate\Pagination\LengthAwarePaginator;
use Meilisearch\Exceptions\ExceptionInterface;
use Modules\Ads\Models\Ad;

/**
 * Visitor search over the `ads` index (Epic 7 D6): the engine finds the ads, the database gives the card data.
 */
interface PublicAdSearchRepository
{
    /**
     * One page of live ads, in engine order, with the first gallery image loaded. An empty `$query` lists the category
     * page order: newest first (D8, until Epic 8 sets the rank).
     *
     * @param  string  $query  Already normalized (SearchTextNormalizer).
     * @param  list<string>  $filters  Engine filter expressions, all of which must hold (PublicAdFilters).
     * @return LengthAwarePaginator<int, Ad>
     *
     * @throws ExceptionInterface when the engine cannot be reached or fails.
     */
    public function search(string $query, int $page, int $perPage, array $filters = []): LengthAwarePaginator;
}
