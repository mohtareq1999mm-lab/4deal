<?php

namespace Modules\Ads\Repositories;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdRevision;
use Modules\Subscriptions\Enums\SubscriptionStatus;

class EloquentAdRepository implements AdRepository
{
    private const OWNER_VIEW = ['category', 'fieldValues', 'media', 'openRevision', 'latestRevision', 'subscription', 'currentHomePlacement'];

    private const ADMIN_VIEW = [...self::OWNER_VIEW, 'user'];

    /** When the item entered the queue: its open revision, or the ad itself. */
    private const QUEUED_AT = "COALESCE((SELECT MIN(r.submitted_at) FROM ad_revisions r WHERE r.ad_id = ads.id AND r.status = 'open'), ads.submitted_at)";

    public function existsInCategory(int $categoryId): bool
    {
        return Ad::query()->where('category_id', $categoryId)->exists();
    }

    public function existsInLocation(int $locationId): bool
    {
        return Ad::query()->where('area_id', $locationId)->exists();
    }

    public function create(array $attributes): Ad
    {
        return Ad::query()->create($attributes);
    }

    public function addFieldValues(Ad $ad, array $rows): void
    {
        if ($rows !== []) {
            $ad->fieldValues()->createMany($rows);
        }
    }

    public function addMedia(Ad $ad, array $rows): void
    {
        if ($rows !== []) {
            $ad->media()->createMany($rows);
        }
    }

    public function slotCandidates(int $userId): Collection
    {
        return Ad::query()
            ->where('user_id', $userId)
            ->where('source', 'free')
            ->where('status', '!=', AdStatus::Rejected->value)
            ->get(['id', 'user_id', 'status', 'suspension_mode', 'published_at']);
    }

    public function paginateOwned(int $userId, ?string $status, int $perPage): LengthAwarePaginator
    {
        return Ad::query()
            ->with(self::OWNER_VIEW)
            ->where('user_id', $userId)
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->paginate($perPage);
    }

    public function findOwned(int $userId, int $adId): ?Ad
    {
        return Ad::query()->with(self::OWNER_VIEW)->where('user_id', $userId)->find($adId);
    }

    public function loadOwnerView(Ad $ad): Ad
    {
        return $ad->load(self::OWNER_VIEW);
    }

    public function paginateReviewQueue(array $filters, int $perPage): LengthAwarePaginator
    {
        $type = $filters['type'] ?? null;

        return Ad::query()
            ->with(['category', 'user', 'openRevision', 'fieldValues', 'media'])
            ->whereDoesntHave('subscription', fn (Builder $subscription) => $subscription->where('status', SubscriptionStatus::Ended->value)->orWhere('ends_at', '<=', now()))
            ->where(fn (Builder $query) => $query->where('status', AdStatus::Pending->value)->orWhereHas('openRevision'))
            ->when($type === 'new', fn (Builder $query) => $query->where('status', AdStatus::Pending->value)->whereNull('rejection_reason'))
            ->when($type === 'resubmit', fn (Builder $query) => $query->where('status', AdStatus::Pending->value)->whereNotNull('rejection_reason'))
            ->when(in_array($type, ['edit', 'replace', 'correction'], true), fn (Builder $query) => $query->whereHas('openRevision', fn (Builder $revision) => $revision->where('type', $type)))
            ->when(isset($filters['category_ids']), fn (Builder $query) => $query->whereIn('category_id', $filters['category_ids']))
            ->when(isset($filters['area_id']), fn (Builder $query) => $query->where('area_id', $filters['area_id']))
            ->when(isset($filters['governorate_id']), fn (Builder $query) => $query->whereHas('area', fn (Builder $area) => $area->where('parent_id', $filters['governorate_id'])))
            ->when(isset($filters['from']), fn (Builder $query) => $query->whereRaw(self::QUEUED_AT.' >= ?', [$filters['from']]))
            ->when(isset($filters['to']), fn (Builder $query) => $query->whereRaw(self::QUEUED_AT.' <= ?', [$filters['to']]))
            ->orderByRaw(self::QUEUED_AT)
            ->orderBy('id')
            ->paginate($perPage);
    }

    public function paginateForAdmin(array $filters, int $perPage): LengthAwarePaginator
    {
        return Ad::query()
            ->with(['category', 'user'])
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(isset($filters['category_id']), fn (Builder $query) => $query->where('category_id', $filters['category_id']))
            ->when(isset($filters['area_id']), fn (Builder $query) => $query->where('area_id', $filters['area_id']))
            ->when(isset($filters['user_id']), fn (Builder $query) => $query->where('user_id', $filters['user_id']))
            ->latest('id')
            ->paginate($perPage);
    }

    public function findForAdmin(int $adId): ?Ad
    {
        return Ad::query()->with(self::ADMIN_VIEW)->find($adId);
    }

    public function findForUpdate(int $adId): ?Ad
    {
        return Ad::query()->lockForUpdate()->find($adId);
    }

    public function update(Ad $ad, array $attributes): Ad
    {
        $ad->update($attributes);

        return $ad;
    }

    public function storeReviewNumbers(int $adId, array $numbers): void
    {
        // A query update fires no model events, so Scout does not sync on its own; the caller reindexes.
        Ad::withTrashed()->whereKey($adId)->update($numbers);
    }

    public function openRevisionForUpdate(Ad $ad): ?AdRevision
    {
        return $ad->revisions()->where('status', 'open')->lockForUpdate()->first();
    }

    public function updateRevision(AdRevision $revision, array $attributes): AdRevision
    {
        $revision->update($attributes);

        return $revision;
    }

    public function replaceFieldValues(Ad $ad, array $fieldIds, array $rows): void
    {
        $ad->fieldValues()->whereIn('category_field_id', $fieldIds)->delete();
        $this->addFieldValues($ad, $rows);
    }

    public function replaceMedia(Ad $ad, array $slots, array $rows): array
    {
        $old = $ad->media()->where(fn (Builder $query) => $query
            ->whereIn('category_field_id', array_filter($slots, fn (?int $slot): bool => $slot !== null))
            ->when(in_array(null, $slots, true), fn (Builder $inner) => $inner->orWhereNull('category_field_id')));
        $uploadIds = $old->pluck('media_upload_id')->filter()->map(fn ($id): int => (int) $id)->values()->all();
        $old->delete();
        $this->addMedia($ad, $rows);

        return $uploadIds;
    }

    public function createRevision(Ad $ad, array $attributes): AdRevision
    {
        return $ad->revisions()->create($attributes);
    }

    public function delete(Ad $ad): void
    {
        $ad->update(['subscription_position' => null]);
        $ad->delete();
    }

    public function publishedInSubscriptionForUpdate(int $subscriptionId): Collection
    {
        return Ad::query()->where('subscription_id', $subscriptionId)->whereIn('status', [AdStatus::Live->value, AdStatus::Paused->value])->lockForUpdate()->get();
    }

    public function pendingInSubscriptionForUpdate(int $subscriptionId): Collection
    {
        return Ad::query()->where('subscription_id', $subscriptionId)->where('status', AdStatus::Pending->value)->lockForUpdate()->get();
    }

    public function stoppedOfUserForUpdate(int $userId): Collection
    {
        return Ad::query()->where('user_id', $userId)->whereNotNull('stopped_at')->orderByRaw('COALESCE(published_at, submitted_at)')->orderBy('id')->lockForUpdate()->get();
    }

    public function stoppedSinceForUpdate(CarbonInterface $at): Collection
    {
        return Ad::query()->where('stopped_at', '<=', $at)->orderBy('id')->lockForUpdate()->get();
    }
}
