<?php

namespace Modules\Ads\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Enums\ContactEventType;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdContactEvent;
use Modules\Ads\Support\AdSearchDocument;

class EloquentPublicAdRepository implements PublicAdRepository
{
    public function __construct(private AdSearchDocument $visibility) {}

    public function findPublic(int $adId): ?Ad
    {
        $ad = Ad::query()
            ->with(['category', 'fieldValues', 'media'])
            ->where('status', AdStatus::Live->value)
            ->where('expires_at', '>', now())
            ->find($adId);

        // Same rule as the search index (Epic 7 D14): a hidden category (or ancestor) or area (or governorate) hides the ad.
        return $ad !== null && $this->visibility->shouldBeSearchable($ad) ? $ad : null;
    }

    public function recordContactEvent(Ad $ad, int $userId, ContactEventType $type): void
    {
        AdContactEvent::query()->create(['ad_id' => $ad->id, 'user_id' => $userId, 'type' => $type->value]);
    }

    public function findWithTrashed(int $adId): ?Ad
    {
        return Ad::withTrashed()->find($adId);
    }

    public function hasContactEvent(int $adId, int $userId, ContactEventType $type): bool
    {
        return AdContactEvent::query()->where('ad_id', $adId)->where('user_id', $userId)->where('type', $type->value)->exists();
    }

    public function relatedCandidateIds(int $categoryId): array
    {
        return $this->eligibleRelated()->where('category_id', $categoryId)->get()
            ->filter(fn (Ad $ad): bool => $this->visibility->shouldBeSearchable($ad))->pluck('id')->all();
    }

    public function relatedCards(array $ids): Collection
    {
        $ads = $this->eligibleRelated()->whereIn('id', $ids)->with('media')->get()->keyBy('id');

        return new Collection(collect($ids)->map(fn (int $id): ?Ad => $ads->get($id))->filter(fn (?Ad $ad): bool => $ad !== null && $this->visibility->shouldBeSearchable($ad))->values()->all());
    }

    public function sitemapAds(): iterable
    {
        $visibility = new AdSearchDocument(memoize: true);
        $query = Ad::query()->where('status', AdStatus::Live->value)->where('expires_at', '>', now());

        foreach ($query->lazyById(500) as $ad) {
            if ($visibility->shouldBeSearchable($ad)) {
                yield $ad;
            }
        }
    }

    /**
     * @return Builder<Ad>
     */
    private function eligibleRelated(): Builder
    {
        return Ad::query()->where('status', AdStatus::Live->value)->where('expires_at', '>', now())
            ->whereHas('subscription', fn ($subscription) => $subscription->running()->where('related_ads', true));
    }
}
