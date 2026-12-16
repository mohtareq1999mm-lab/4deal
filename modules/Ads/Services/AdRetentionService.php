<?php

namespace Modules\Ads\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Events\AdExpired;
use Modules\Ads\Events\AdPurged;
use Modules\Ads\Notifications\AdExpiredNotification;
use Modules\Ads\Repositories\AdLifecycleRepository;
use Modules\Ads\Repositories\AdRepository;

/**
 * The two daily jobs on stored ads. Expiry (D11) moves live and paused ads past their date to `expired`; a pause does
 * not stop the clock. Purge (D15) removes an ad for good one month after it was deleted. Each ad runs in its own
 * transaction.
 */
class AdRetentionService
{
    public const PURGE_AFTER_MONTHS = 1;

    public function __construct(private AdLifecycleRepository $lifecycle, private AdRepository $ads) {}

    /**
     * @return int How many ads were expired.
     */
    public function expire(): int
    {
        $expired = 0;

        foreach ($this->lifecycle->idsDueToExpire(now()) as $adId) {
            $expired += (int) DB::transaction(function () use ($adId): bool {
                $ad = $this->ads->findForUpdate($adId);

                if ($ad === null || ! in_array($ad->status, [AdStatus::Live, AdStatus::Paused], true) || $ad->expires_at === null || $ad->expires_at->isFuture()) {
                    return false;
                }

                $ad->status->assertCanMoveTo(AdStatus::Expired);
                $this->ads->update($ad, ['status' => AdStatus::Expired]);
                $ad->user->notify(new AdExpiredNotification($ad->id, $ad->title));
                AdExpired::dispatch($ad->id, $ad->user_id);

                return true;
            });
        }

        return $expired;
    }

    /**
     * Files go after the commit, so a failed purge never loses a file whose ad still exists.
     *
     * @return int How many ads were removed.
     */
    public function purge(): int
    {
        $purged = 0;

        foreach ($this->lifecycle->idsDeletedBefore(now()->subMonths(self::PURGE_AFTER_MONTHS)) as $adId) {
            $paths = DB::transaction(function () use ($adId): ?array {
                $ad = $this->lifecycle->findTrashedForUpdate($adId);

                if ($ad === null) {
                    return null;
                }

                $paths = $this->lifecycle->purge($ad);
                AdPurged::dispatch($adId);

                return $paths;
            });

            if ($paths !== null) {
                Storage::disk('media')->delete($paths);
                $purged++;
            }
        }

        return $purged;
    }
}
