<?php

namespace Modules\Ads\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use App\Support\Time\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\HomePlacement;
use Modules\Ads\Repositories\HomePlacementRepository;
use Modules\Audit\Actions\AuditLogger;
use Modules\Identity\Models\User;
use Modules\Settings\Services\HomePageService;

/**
 * The Admin's home slider (Epic 8 D8, D9, D17): place a nominated paid ad, or any live ad by override, with a start and an
 * end to the hour (Cairo time); change, end and reorder the placements. An ad has one current placement. Every change is
 * audited and clears the public home cache.
 */
class HomePlacementService
{
    public function __construct(
        private HomePlacementRepository $placements,
        private HomePageService $page,
        private AuditLogger $audit,
        private BusinessTime $time,
    ) {}

    /**
     * @return Collection<int, Ad>
     */
    public function eligible(): Collection
    {
        return $this->placements->eligibleAds();
    }

    /**
     * @return Collection<int, HomePlacement>
     */
    public function list(): Collection
    {
        return $this->placements->current();
    }

    /**
     * @throws ApiException 404 unknown ad; 409 `ads.invalid_state` (the ad is not live and visible, is not nominated or
     *                      not in a running subscription whose package allows the home page, or has a placement);
     *                      422 `validation.failed` for a bad window
     */
    public function create(Admin $actor, int $adId, string $startsAt, string $endsAt, bool $override): HomePlacement
    {
        $placement = DB::transaction(function () use ($actor, $adId, $startsAt, $endsAt, $override): HomePlacement {
            $ad = $this->placements->lockAd($adId) ?? throw new ApiException(ErrorCode::NotFound);
            [$start, $end] = $this->window($startsAt, $endsAt);

            if (! $this->placements->visible($ad) || (! $override && ! $this->isNominatedPaid($ad)) || $this->placements->currentForAd($adId) !== null) {
                throw new ApiException(ErrorCode::AdsInvalidState);
            }

            $placement = $this->placements->create([
                'ad_id' => $ad->id,
                'subscription_id' => $override ? null : $ad->subscription_id,
                'starts_at' => $start,
                'ends_at' => $end,
                'is_override' => $override,
                'created_by_admin_id' => $actor->id,
            ]);
            $this->audit->log($override ? 'home_placement.override_created' : 'home_placement.created', $ad, new: $this->snapshot($placement), actor: $actor);

            return $placement;
        });

        $this->page->forget();

        return $placement;
    }

    /**
     * @param  array{starts_at?: string, ends_at?: string}  $data
     *
     * @throws ApiException 404 unknown placement; 409 `ads.invalid_state` when it has ended; 422 `validation.failed` for a bad window
     */
    public function update(Admin $actor, int $id, array $data): HomePlacement
    {
        $placement = DB::transaction(function () use ($actor, $id, $data): HomePlacement {
            $placement = $this->openPlacement($id);
            $old = $this->snapshot($placement);
            [$start, $end] = $this->window($data['starts_at'] ?? $this->time->toCairoHour($placement->starts_at), $data['ends_at'] ?? $this->time->toCairoHour($placement->ends_at));
            $this->placements->update($placement, ['starts_at' => $start, 'ends_at' => $end]);
            $this->audit->log('home_placement.updated', $placement->ad, $old, $this->snapshot($placement), actor: $actor);

            return $placement;
        });

        $this->page->forget();

        return $placement;
    }

    /**
     * @throws ApiException 404 unknown placement; 409 `ads.invalid_state` when it has already ended
     */
    public function end(Admin $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id): void {
            $placement = $this->openPlacement($id);
            $this->placements->end($placement, now());
            $this->audit->log('home_placement.ended', $placement->ad, $this->snapshot($placement), actor: $actor);
        });

        $this->page->forget();
    }

    /**
     * Sets the slider order. The list must hold every current placement exactly once.
     *
     * @param  list<int>  $ids
     * @return Collection<int, HomePlacement>
     *
     * @throws ApiException 409 `ads.invalid_state` when the list does not match the current placements
     */
    public function reorder(Admin $actor, array $ids): Collection
    {
        DB::transaction(function () use ($actor, $ids): void {
            $current = $this->placements->current()->pluck('id')->all();

            if (count($ids) !== count(array_unique($ids)) || array_diff($ids, $current) !== [] || array_diff($current, $ids) !== []) {
                throw new ApiException(ErrorCode::AdsInvalidState);
            }

            $this->placements->setOrder($ids);
            $this->audit->log('home_placement.reordered', old: ['order' => $current], new: ['order' => $ids], actor: $actor);
        });

        $this->page->forget();

        return $this->placements->current();
    }

    /**
     * The owner turned the nomination off: the ad's current placement ends at once (D8). Call it in the transaction that
     * holds the ad's lock; the caller clears the home cache after the commit when this returns true.
     */
    public function endForWithdrawnNomination(User $actor, Ad $ad): bool
    {
        $placement = $this->placements->currentForAd($ad->id);

        if ($placement === null) {
            return false;
        }

        $this->placements->end($placement, now());
        $this->audit->log('home_placement.ended', $ad, $this->snapshot($placement), reason: __('audit.nomination_withdrawn'), actor: $actor);

        return true;
    }

    private function isNominatedPaid(Ad $ad): bool
    {
        return $ad->show_on_home_page && $ad->subscription !== null && $ad->subscription->isRunning() && $ad->subscription->home_page_slots > 0;
    }

    /**
     * @throws ApiException
     */
    private function openPlacement(int $id): HomePlacement
    {
        $placement = $this->placements->findForUpdate($id) ?? throw new ApiException(ErrorCode::NotFound);

        return $placement->ended_at !== null || $placement->ends_at->isPast() ? throw new ApiException(ErrorCode::AdsInvalidState) : $placement;
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable} the start and end as UTC instants
     *
     * @throws ApiException 422 `validation.failed` when the end is not after the start, or is already past
     */
    private function window(string $startsAt, string $endsAt): array
    {
        [$start, $end] = [$this->time->fromCairoHour($startsAt), $this->time->fromCairoHour($endsAt)];

        if ($end <= $start) {
            throw new ApiException(ErrorCode::ValidationFailed, ['ends_at' => [__('errors.home.end_not_after_start')]]);
        }

        if ($end->isPast()) {
            throw new ApiException(ErrorCode::ValidationFailed, ['ends_at' => [__('errors.home.end_in_past')]]);
        }

        return [$start, $end];
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(HomePlacement $placement): array
    {
        return [
            'ad_id' => $placement->ad_id,
            'is_override' => $placement->is_override,
            'starts_at' => $this->time->toCairoHour($placement->starts_at),
            'ends_at' => $this->time->toCairoHour($placement->ends_at),
            'position' => $placement->position,
        ];
    }
}
