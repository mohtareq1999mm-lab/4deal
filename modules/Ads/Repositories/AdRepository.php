<?php

namespace Modules\Ads\Repositories;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdRevision;

interface AdRepository
{
    /**
     * True when any ad that is not soft-deleted sits in the category (D30: every status counts).
     */
    public function existsInCategory(int $categoryId): bool;

    /**
     * True when any ad that is not soft-deleted has the location as its area (D43).
     */
    public function existsInLocation(int $locationId): bool;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Ad;

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function addFieldValues(Ad $ad, array $rows): void;

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function addMedia(Ad $ad, array $rows): void;

    /**
     * The free ads of a user that can hold a slot: not soft-deleted, not rejected and not paid (D7; a paid ad holds a place in its subscription). Only the columns the slot rule
     * reads are loaded; AllowanceService decides which of them really hold one.
     *
     * @return Collection<int, Ad>
     */
    public function slotCandidates(int $userId): Collection;

    /**
     * @return LengthAwarePaginator<int, Ad>
     */
    public function paginateOwned(int $userId, ?string $status, int $perPage): LengthAwarePaginator;

    public function findOwned(int $userId, int $adId): ?Ad;

    /**
     * Loads what the owner resource shows.
     */
    public function loadOwnerView(Ad $ad): Ad;

    /**
     * Pending ads and ads with an open revision, oldest submission first. Filters: `type` (ReviewType value),
     * `category_ids`, `governorate_id`, `area_id`, `from` and `to` (UTC `Y-m-d H:i:s`).
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Ad>
     */
    public function paginateReviewQueue(array $filters, int $perPage): LengthAwarePaginator;

    /**
     * Every ad that is not deleted, newest first. Filters: `status`, `category_id`, `area_id`, `user_id`.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Ad>
     */
    public function paginateForAdmin(array $filters, int $perPage): LengthAwarePaginator;

    /**
     * The ad with everything the Admin view shows; null when there is no such ad.
     */
    public function findForAdmin(int $adId): ?Ad;

    /**
     * Locks the ad row; call inside a transaction.
     */
    public function findForUpdate(int $adId): ?Ad;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Ad $ad, array $attributes): Ad;

    /**
     * Writes the ad's review numbers, which the search index sorts by (Epic 9 D9). Deleted ads are written too.
     *
     * @param  array{review_count: int, good_review_count: int, rating_average: float}  $numbers
     */
    public function storeReviewNumbers(int $adId, array $numbers): void;

    /**
     * The ad's open revision, locked; call inside a transaction.
     */
    public function openRevisionForUpdate(Ad $ad): ?AdRevision;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateRevision(AdRevision $revision, array $attributes): AdRevision;

    /**
     * Replaces the value rows of the given fields (and only those) with `$rows`.
     *
     * @param  list<int>  $fieldIds
     * @param  list<array<string, mixed>>  $rows
     */
    public function replaceFieldValues(Ad $ad, array $fieldIds, array $rows): void;

    /**
     * Replaces the media rows of the given slots (a category field id, or null for the gallery) with `$rows` and returns
     * the upload ids the removed rows used.
     *
     * @param  list<int|null>  $slots
     * @param  list<array<string, mixed>>  $rows
     * @return list<int>
     */
    public function replaceMedia(Ad $ad, array $slots, array $rows): array;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createRevision(Ad $ad, array $attributes): AdRevision;

    /**
     * Soft deletes the ad. A paid ad gives up its place in the subscription first (the unique index counts deleted rows).
     */
    public function delete(Ad $ad): void;

    /**
     * The live and paused ads of a subscription, locked; call inside a transaction.
     *
     * @return Collection<int, Ad>
     */
    public function publishedInSubscriptionForUpdate(int $subscriptionId): Collection;

    /**
     * The pending ads of a subscription, locked; call inside a transaction.
     *
     * @return Collection<int, Ad>
     */
    public function pendingInSubscriptionForUpdate(int $subscriptionId): Collection;

    /**
     * The ads the end of a subscription stopped (`stopped_at` set, not deleted) that belong to the user, oldest first by
     * first publication (a never published ad by its submission), then id; locked. Call inside a transaction.
     *
     * @return Collection<int, Ad>
     */
    public function stoppedOfUserForUpdate(int $userId): Collection;

    /**
     * Every stopped ad of every user whose clock started at or before `$at`, locked; call inside a transaction.
     *
     * @return Collection<int, Ad>
     */
    public function stoppedSinceForUpdate(CarbonInterface $at): Collection;
}
