<?php

namespace Modules\Locations\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Locations\Contracts\LocationLiveAds;
use Modules\Locations\Contracts\LocationUsage;
use Modules\Locations\Models\Location;
use Modules\Locations\Repositories\LocationRepository;

/**
 * The Admin side of the location tree: two fixed levels (governorate, then area). Every write is audited in its
 * transaction, then the cached tree is cleared once the transaction has committed.
 */
class LocationService
{
    public function __construct(
        private LocationRepository $locations,
        private LocationTree $tree,
        private LocationUsage $usage,
        private AuditLogger $audit,
        private LocationLiveAds $liveAds,
    ) {}

    /**
     * The whole tree, hidden locations included.
     *
     * @return list<array<string, mixed>>
     */
    public function tree(): array
    {
        return $this->tree->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function visibleTree(string $language): array
    {
        return $this->tree->visible($language);
    }

    /**
     * @param  array<string, string|null>  $name  Language code to text; Arabic is required.
     */
    public function create(Admin $actor, array $name, ?int $parentId): Location
    {
        $name = $this->cleanName($name);

        $location = DB::transaction(function () use ($actor, $name, $parentId): Location {
            $this->assertParentIsGovernorate($parentId === null ? null : $this->locations->findForUpdate($parentId), $parentId);

            $location = $this->locations->create([
                'parent_id' => $parentId,
                'name' => $name,
                'position' => $this->locations->nextPosition($parentId),
            ]);
            $this->audit->log('location.created', $location, new: ['name' => $name, 'parent' => $parentId], actor: $actor);

            return $location;
        });

        $this->tree->forget();

        return $location;
    }

    /**
     * @param  array<string, string|null>  $name
     */
    public function rename(Admin $actor, Location $location, array $name): Location
    {
        $name = $this->cleanName($name);

        DB::transaction(function () use ($actor, &$location, $name): void {
            $location = $this->locations->findForUpdate($location->id) ?? $location;
            $old = $location->getTranslations('name');
            $this->locations->update($location, ['name' => $name]);
            $this->audit->log('location.updated', $location, ['name' => $old], ['name' => $name], actor: $actor);
        });

        $this->tree->forget();

        return $location;
    }

    /**
     * @param  bool  $confirm  Hide even when live ads sit in the location (Epic 7 D17).
     *
     * @throws ApiException 409 locations.hide_has_live_ads with meta.live_ads_count.
     */
    public function hide(Admin $actor, Location $location, bool $confirm = false): Location
    {
        return $this->setHidden($actor, $location, true, $confirm);
    }

    public function show(Admin $actor, Location $location): Location
    {
        return $this->setHidden($actor, $location, false);
    }

    /**
     * Refused when the location has areas or a LocationUsage says something points at it.
     */
    public function remove(Admin $actor, Location $location): void
    {
        try {
            DB::transaction(function () use ($actor, $location): void {
                if ($this->locations->hasChildren($location) || $this->usage->isUsed($location)) {
                    throw new ApiException(ErrorCode::LocationsInUse);
                }

                $this->audit->log('location.removed', $location, ['name' => $location->getTranslations('name'), 'parent' => $location->parent_id], actor: $actor);
                $this->locations->delete($location);
            });
        } catch (QueryException $exception) {
            // A user chose this area between the check and the delete: the foreign key refuses the delete.
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }

            throw new ApiException(ErrorCode::LocationsInUse);
        }

        $this->tree->forget();
    }

    /**
     * @param  list<int>  $ids  Exactly the current siblings under the parent, in the new order.
     */
    public function reorder(Admin $actor, ?int $parentId, array $ids): void
    {
        DB::transaction(function () use ($actor, $parentId, $ids): void {
            $parent = $parentId === null ? null : $this->locations->findForUpdate($parentId);
            $current = $this->locations->siblingIds($parentId);
            $sortedCurrent = $current;
            $sortedIds = $ids;
            sort($sortedCurrent);
            sort($sortedIds);

            if ($sortedCurrent !== $sortedIds) {
                throw new ApiException(ErrorCode::ValidationFailed, ['ids' => [ErrorCode::ValidationFailed->message()]]);
            }

            $this->locations->setPositions($ids);
            $this->audit->log(
                'location.reordered',
                $parent,
                ['order' => $current],
                ['order' => $ids],
                actor: $actor,
            );
        });

        $this->tree->forget();
    }

    private function setHidden(Admin $actor, Location $location, bool $hidden, bool $confirm = false): Location
    {
        if (($location->hidden_at !== null) === $hidden) {
            return $location;
        }

        $liveAds = $hidden && ! $confirm ? $this->liveAds->countLiveAds($location->id) : 0;

        if ($liveAds > 0) {
            throw new ApiException(ErrorCode::LocationsHideHasLiveAds, meta: ['live_ads_count' => $liveAds]);
        }

        DB::transaction(function () use ($actor, $location, $hidden): void {
            $this->locations->update($location, ['hidden_at' => $hidden ? now() : null]);
            $this->audit->log($hidden ? 'location.hidden' : 'location.shown', $location, actor: $actor);
        });

        $this->tree->forget();

        return $location;
    }

    private function assertParentIsGovernorate(?Location $parent, ?int $parentId): void
    {
        if ($parentId !== null && $parent?->parent_id !== null) {
            throw new ApiException(ErrorCode::LocationsInvalidParent);
        }
    }

    /**
     * Drops an empty English name so it falls back to Arabic.
     *
     * @param  array<string, string|null>  $name
     * @return array<string, string>
     */
    private function cleanName(array $name): array
    {
        return array_filter(Arr::only($name, ['ar', 'en']), fn (?string $text): bool => $text !== null && $text !== '');
    }
}
