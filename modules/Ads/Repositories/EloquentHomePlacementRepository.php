<?php

namespace Modules\Ads\Repositories;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\HomePlacement;
use Modules\Ads\Support\AdSearchDocument;

class EloquentHomePlacementRepository implements HomePlacementRepository
{
    public function __construct(private AdSearchDocument $document) {}

    public function current(): Collection
    {
        return HomePlacement::query()->current()->with('ad')->orderBy('position')->orderByDesc('id')->get();
    }

    public function shownAds(): Collection
    {
        $placements = HomePlacement::query()->current()->where('starts_at', '<=', now())
            ->whereHas('ad', fn ($ad) => $ad->where('status', AdStatus::Live->value)->where('expires_at', '>', now()))
            ->with('ad.media')->orderBy('position')->orderByDesc('id')->get();

        return new Collection($placements->map(fn (HomePlacement $placement): Ad => $placement->ad)->filter(fn (Ad $ad): bool => $this->visible($ad))->values()->all());
    }

    public function eligibleAds(): Collection
    {
        $ads = Ad::query()->where('status', AdStatus::Live->value)->where('expires_at', '>', now())->where('show_on_home_page', true)
            ->whereHas('subscription', fn ($subscription) => $subscription->running()->where('home_page_slots', '>', 0))
            ->whereDoesntHave('currentHomePlacement')->orderBy('id')->get();

        return new Collection($ads->filter(fn (Ad $ad): bool => $this->visible($ad))->values()->all());
    }

    public function lockAd(int $adId): ?Ad
    {
        return Ad::query()->with('subscription')->lockForUpdate()->find($adId);
    }

    public function visible(Ad $ad): bool
    {
        return $this->document->shouldBeSearchable($ad);
    }

    public function currentForAd(int $adId): ?HomePlacement
    {
        return HomePlacement::query()->current()->where('ad_id', $adId)->first();
    }

    public function findForUpdate(int $id): ?HomePlacement
    {
        return HomePlacement::query()->with('ad')->lockForUpdate()->find($id);
    }

    public function create(array $attributes): HomePlacement
    {
        return HomePlacement::query()->create($attributes)->load('ad');
    }

    public function update(HomePlacement $placement, array $attributes): HomePlacement
    {
        $placement->update($attributes);

        return $placement;
    }

    public function end(HomePlacement $placement, CarbonInterface $at): void
    {
        $placement->update(['ended_at' => $at]);
    }

    public function setOrder(array $ids): void
    {
        foreach ($ids as $index => $id) {
            HomePlacement::query()->whereKey($id)->update(['position' => $index + 1]);
        }
    }
}
