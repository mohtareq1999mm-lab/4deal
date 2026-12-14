<?php

namespace Modules\Ads\Repositories;

use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdContactEvent;

class EloquentPublicAdRepository implements PublicAdRepository
{
    public function findPublic(int $adId): ?Ad
    {
        return Ad::query()
            ->with(['category', 'fieldValues', 'media'])
            ->where('status', AdStatus::Live->value)
            ->where('expires_at', '>', now())
            ->find($adId);
    }

    public function recordContactEvent(Ad $ad, int $userId, string $type): void
    {
        AdContactEvent::query()->create(['ad_id' => $ad->id, 'user_id' => $userId, 'type' => $type]);
    }
}
