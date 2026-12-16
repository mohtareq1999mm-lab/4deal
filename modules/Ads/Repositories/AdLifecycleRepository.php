<?php

namespace Modules\Ads\Repositories;

use Carbon\CarbonInterface;
use Illuminate\Support\LazyCollection;
use Modules\Ads\Models\Ad;

/**
 * The queries of pause, delete, renew, expiry and purge (E3-05, E3-03). Kept apart from `AdRepository` so the ad
 * read and write paths do not grow.
 */
interface AdLifecycleRepository
{
    /**
     * The owner's ad (not soft-deleted) with its renew inputs loaded, row locked; call inside a transaction.
     */
    public function findOwnedForUpdate(int $userId, int $adId): ?Ad;

    /**
     * Soft deletes an ad that was never approved and frees its place in a subscription.
     */
    public function softDelete(Ad $ad): void;

    /**
     * Ids of live and paused ads (not deleted) whose `expires_at` is at or before `$now`.
     *
     * @return LazyCollection<int, int>
     */
    public function idsDueToExpire(CarbonInterface $now): LazyCollection;

    /**
     * Ids of ads soft-deleted before `$before`.
     *
     * @return LazyCollection<int, int>
     */
    public function idsDeletedBefore(CarbonInterface $before): LazyCollection;

    /**
     * A soft-deleted ad, row locked; call inside a transaction.
     */
    public function findTrashedForUpdate(int $adId): ?Ad;

    /**
     * Removes the ad for good with its values, revisions, media and contact events, and the upload rows of the ad and
     * of its revisions. A file another ad's media still uses (D39 reference check) is kept, row and file. Returns the
     * storage paths the caller may delete after the commit.
     *
     * @return list<string>
     */
    public function purge(Ad $ad): array;
}
