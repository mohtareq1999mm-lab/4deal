<?php

namespace Modules\Ads\Repositories;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\HomePlacement;

/**
 * The home slider placements (Epic 8 D8, D9, D17).
 */
interface HomePlacementRepository
{
    /**
     * The current placements (see HomePlacement), in slider order: lowest position first, newest first among equals.
     *
     * @return Collection<int, HomePlacement>
     */
    public function current(): Collection;

    /**
     * The ads of the placements that show now: started, the ad live, unexpired and visible. Slider order, with `media`.
     *
     * @return Collection<int, Ad>
     */
    public function shownAds(): Collection;

    /**
     * The ads the Admin may place: nominated, live, visible, in a running subscription whose package allows the home
     * page, and with no current placement.
     *
     * @return Collection<int, Ad>
     */
    public function eligibleAds(): Collection;

    /**
     * Reads the ad with a lock, with its subscription; call it inside a transaction.
     */
    public function lockAd(int $adId): ?Ad;

    public function visible(Ad $ad): bool;

    public function currentForAd(int $adId): ?HomePlacement;

    /**
     * Reads the placement with a lock; call it inside a transaction.
     */
    public function findForUpdate(int $id): ?HomePlacement;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): HomePlacement;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(HomePlacement $placement, array $attributes): HomePlacement;

    public function end(HomePlacement $placement, CarbonInterface $at): void;

    /**
     * Sets the slider order: the first id gets position 1.
     *
     * @param  list<int>  $ids
     */
    public function setOrder(array $ids): void;
}
