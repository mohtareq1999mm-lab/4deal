<?php

namespace Modules\Ads\Repositories;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Modules\Ads\Models\Ad;

/**
 * The category-top queue storage (Epic 8 D1 to D4, D16): the place of each ad on `ads` and the turn of each leaf category.
 */
interface AdQueueRepository
{
    /**
     * Reads the queue columns from the database into the ad (a loaded ad can be stale), without marking it changed.
     */
    public function refreshQueueColumns(Ad $ad): void;

    /**
     * Locks the category's turn row (created when missing); call inside a transaction.
     *
     * @return array{first_ad_id: int|null, turn_started_at: CarbonInterface|null, turn_ends_at: CarbonInterface|null}
     */
    public function lockTurn(int $categoryId): array;

    public function setTurn(int $categoryId, ?int $firstAdId, ?CarbonInterface $startedAt, ?CarbonInterface $endsAt): void;

    /**
     * The first ad that rotates (a pinned ad does not).
     */
    public function firstAdId(int $categoryId): ?int;

    public function minPosition(int $categoryId): ?int;

    public function maxPosition(int $categoryId): ?int;

    /**
     * @return list<int> the ads in the queue, first place first
     */
    public function adIds(int $categoryId): array;

    /**
     * @return list<int> the pinned ads in the Admin's order
     */
    /**
     * @return Collection<int, Ad> the ads in the queue, first place first
     */
    public function queueAds(int $categoryId): Collection;

    public function pinnedAdIds(int $categoryId): array;

    /**
     * @return list<int> the ads in the rotation (not pinned), first place first
     */
    public function rotatingAdIds(int $categoryId): array;

    /**
     * Sets the pinned block's order, or pins at the place; null unpins.
     */
    public function setPinPosition(int $adId, ?int $position): void;

    /**
     * Gives the rotating ads the places they hold now, in the new order.
     *
     * @param  list<int>  $adIds
     */
    public function reorderRotating(array $adIds): void;

    /**
     * Puts the ad in the category's queue at the place; the first entry ever is stamped once.
     */
    public function enter(Ad $ad, int $position): void;

    public function moveToPosition(int $adId, int $position): void;

    public function leave(Ad $ad): void;

    /**
     * @return list<int> categories whose first place turn has ended
     */
    public function categoryIdsDue(CarbonInterface $now): array;

    public function find(int $adId): ?Ad;

    /**
     * @return list<int>
     */
    public function adIdsInSubscription(int $subscriptionId): array;

    /**
     * Ads still in a queue whose subscription is no longer running (ended or not active).
     *
     * @return list<int>
     */
    public function endedAdIds(): array;
}
