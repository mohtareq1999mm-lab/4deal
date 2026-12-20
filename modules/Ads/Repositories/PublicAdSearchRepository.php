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
     * One page of live ads, in engine order, with the first gallery image loaded. Without a word the default is the category page
     * order (D8): placement rank, then newest.
     *
     * @param  string  $query  Already normalized (SearchTextNormalizer).
     * @param  list<string>  $filters  Engine filter expressions, all of which must hold (PublicAdFilters).
     * @param  string|null  $sort  relevance, category, newest, price_asc, price_desc, featured or good_reviews; null is relevance with a word, category without.
     * @return LengthAwarePaginator<int, Ad>
     *
     * @throws ExceptionInterface when the engine cannot be reached or fails.
     */
    public function search(string $query, int $page, int $perPage, array $filters = [], ?string $sort = null): LengthAwarePaginator;
}
