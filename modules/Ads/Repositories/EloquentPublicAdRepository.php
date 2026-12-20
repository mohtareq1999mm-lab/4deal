<?php

namespace Modules\Ads\Repositories;

use Modules\Ads\Enums\AdStatus;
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

    public function recordContactEvent(Ad $ad, int $userId, string $type): void
    {
        AdContactEvent::query()->create(['ad_id' => $ad->id, 'user_id' => $userId, 'type' => $type]);
    }
}
