<?php

namespace Modules\Ads\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Ads\Models\Ad;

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
     * The ads of a user that can hold a slot: not soft-deleted and not rejected (D7). Only the columns the slot rule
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
}
