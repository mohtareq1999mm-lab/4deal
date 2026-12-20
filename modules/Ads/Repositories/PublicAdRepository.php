<?php

namespace Modules\Ads\Repositories;

use Modules\Ads\Models\Ad;

interface PublicAdRepository
{
    /**
     * A live ad whose `expires_at` is still in the future (D36) and whose category chain and area are visible (Epic 7 D14), with what the public resource shows; null otherwise.
     */
    public function findPublic(int $adId): ?Ad;

    public function recordContactEvent(Ad $ad, int $userId, string $type): void;
}
