<?php

namespace Modules\Ads\Repositories;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdFieldValue;
use Modules\Locations\Models\Location;

class EloquentAdSearchRepository implements AdSearchRepository
{
    public function findManyForIndex(array $ids): Collection
    {
        return Ad::query()->with('fieldValues')->whereKey($ids)->get();
    }

    public function storeReviewNumbers(int $adId, array $numbers): void
    {
        // A query update fires no model events, so Scout does not sync on its own; the caller reindexes.
        Ad::withTrashed()->whereKey($adId)->update($numbers);
    }

    public function liveIdsInCategories(array $categoryIds): array
    {
        return $this->ids(Ad::query()->whereIn('category_id', $categoryIds));
    }

    public function liveIdsInLocations(array $locationIds): array
    {
        $areaIds = Location::query()->whereIn('parent_id', $locationIds)->pluck('id')->all();

        return $this->ids(Ad::query()->whereIn('area_id', [...$locationIds, ...$areaIds]));
    }

    public function countLiveInCategories(array $categoryIds): int
    {
        return $this->liveUnexpired(Ad::query()->whereIn('category_id', $categoryIds))->count();
    }

    public function countLiveInLocation(int $locationId): int
    {
        $areaIds = Location::query()->where('parent_id', $locationId)->pluck('id')->all();

        return $this->liveUnexpired(Ad::query()->whereIn('area_id', [$locationId, ...$areaIds]))->count();
    }

    public function liveIdsWithOptions(array $optionIds): array
    {
        $adIds = AdFieldValue::query()->whereIn('option_id', $optionIds)->distinct()->pluck('ad_id')->all();

        return $this->ids(Ad::query()->whereKey($adIds));
    }

    public function eachLiveChunk(int $size, Closure $callback): void
    {
        Ad::query()->with('fieldValues')
            ->where('status', AdStatus::Live->value)
            ->where('expires_at', '>', now())
            ->chunkById($size, fn (Collection $ads) => $callback($ads));
    }

    /**
     * @param  Builder<Ad>  $query
     * @return Builder<Ad>
     */
    private function liveUnexpired(Builder $query): Builder
    {
        return $query->where('status', AdStatus::Live->value)->where('expires_at', '>', now());
    }

    /**
     * @param  Builder<Ad>  $query
     * @return list<int>
     */
    private function ids($query): array
    {
        return $query->where('status', AdStatus::Live->value)->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }
}
