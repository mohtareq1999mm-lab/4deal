<?php

namespace Modules\Ads\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;

class EloquentAdRepository implements AdRepository
{
    private const OWNER_VIEW = ['category', 'fieldValues', 'media', 'openRevision'];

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
}
