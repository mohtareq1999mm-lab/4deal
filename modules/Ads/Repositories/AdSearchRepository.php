<?php

namespace Modules\Ads\Repositories;

use Closure;
use Illuminate\Database\Eloquent\Collection;
use Modules\Ads\Models\Ad;

/**
 * The ad reads the search index needs (Epic 7): which ads to reindex, and the ads to build documents from.
 */
interface AdSearchRepository
{
    /**
     * Ads with their field values, deleted ads left out.
     *
     * @param  list<int>  $ids
     * @return Collection<int, Ad>
     */
    public function findManyForIndex(array $ids): Collection;

    /**
     * Ids of live ads, the only ads that can be in the index, in the categories.
     *
     * @param  list<int>  $categoryIds
     * @return list<int>
     */
    public function liveIdsInCategories(array $categoryIds): array;

    /**
     * Ids of live ads in the given areas, or in an area of the given governorates.
     *
     * @param  list<int>  $locationIds
     * @return list<int>
     */
    public function liveIdsInLocations(array $locationIds): array;

    /**
     * @param  list<int>  $optionIds
     * @return list<int>
     */
    public function liveIdsWithOptions(array $optionIds): array;

    /**
     * Live, unexpired ads with their field values, in chunks.
     *
     * @param  Closure(Collection<int, Ad>): void  $callback
     */
    public function eachLiveChunk(int $size, Closure $callback): void;
}
