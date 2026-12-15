<?php

namespace Modules\Ads\Repositories;

use Carbon\CarbonInterface;
use Illuminate\Support\LazyCollection;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdMedia;
use Modules\Ads\Models\MediaUpload;

class EloquentAdLifecycleRepository implements AdLifecycleRepository
{
    public function findOwnedForUpdate(int $userId, int $adId): ?Ad
    {
        return Ad::query()->with(['fieldValues', 'media'])->where('user_id', $userId)->lockForUpdate()->find($adId);
    }

    public function softDelete(Ad $ad): void
    {
        $ad->update(['subscription_position' => null]);
        $ad->delete();
    }

    public function idsDueToExpire(CarbonInterface $now): LazyCollection
    {
        return Ad::query()
            ->select('id')
            ->whereIn('status', [AdStatus::Live->value, AdStatus::Paused->value])
            ->where('expires_at', '<=', $now)
            ->lazyById(500)
            ->map(fn (Ad $ad): int => $ad->id);
    }

    public function idsDeletedBefore(CarbonInterface $before): LazyCollection
    {
        return Ad::onlyTrashed()
            ->select('id')
            ->where('deleted_at', '<', $before)
            ->lazyById(500)
            ->map(fn (Ad $ad): int => $ad->id);
    }

    public function findTrashedForUpdate(int $adId): ?Ad
    {
        return Ad::onlyTrashed()->lockForUpdate()->find($adId);
    }

    public function purge(Ad $ad): array
    {
        $uploads = MediaUpload::query()
            ->where('ad_id', $ad->id)
            ->orWhereIn('ad_revision_id', $ad->revisions()->select('id'))
            ->get();
        $paths = $uploads->pluck('path')
            ->merge(AdMedia::query()->where('ad_id', $ad->id)->whereNotNull('path')->pluck('path'))
            ->unique()
            ->values();
        $stillUsed = AdMedia::query()->where('ad_id', '!=', $ad->id)->whereIn('path', $paths)->pluck('path')->all();
        $releasable = $paths->diff($stillUsed)->values()->all();

        MediaUpload::query()->whereKey($uploads->pluck('id'))->whereIn('path', $releasable)->delete();
        $ad->forceDelete();

        return $releasable;
    }
}
