<?php

namespace Modules\Ads\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Ads\Enums\ContactEventType;
use Modules\Ads\Models\Ad;

interface PublicAdRepository
{
    /**
     * A live ad whose `expires_at` is still in the future (D36) and whose category chain and area are visible (Epic 7 D14), with what the public resource shows; null otherwise.
     */
    public function findPublic(int $adId): ?Ad;

    public function recordContactEvent(Ad $ad, int $userId, ContactEventType $type): void;

    /**
     * The ad in any status, soft-deleted ones included (Epic 9 D3 tells a deleted ad from a missing one); null when there is no such row.
     */
    public function findWithTrashed(int $adId): ?Ad;

    /**
     * True when the user has at least one contact event of this type on the ad, at any time (Epic 9 D2).
     */
    public function hasContactEvent(int $adId, int $userId, ContactEventType $type): bool;

    /**
     * Ids of live, visible, unexpired ads in this leaf category under a running subscription with the `related_ads` right (Epic 8 D11).
     *
     * @return list<int>
     */
    public function relatedCandidateIds(int $categoryId): array;

    /**
     * The ads for those ids that are still eligible (`media` loaded), in the order of the ids.
     *
     * @param  list<int>  $ids
     * @return Collection<int, Ad>
     */
    public function relatedCards(array $ids): Collection;

    /**
     * Every ad that is live, unexpired and visible by the search index rule (Epic 7 D4, D14), by id.
     *
     * @return iterable<int, Ad>
     */
    public function sitemapAds(): iterable;
}
