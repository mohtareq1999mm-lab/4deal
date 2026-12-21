<?php

namespace Modules\Reviews\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Reviews\Enums\ReviewStatus;
use Modules\Reviews\Models\AdvertiserRating;
use Modules\Reviews\Models\Review;

class EloquentReviewRepository implements ReviewRepository
{
    public function findByUser(int $adId, int $userId): ?Review
    {
        return Review::query()->where('ad_id', $adId)->where('user_id', $userId)->first();
    }

    public function create(array $attributes): Review
    {
        return Review::query()->create($attributes);
    }

    public function update(Review $review, array $attributes): Review
    {
        $review->fill($attributes)->save();

        return $review;
    }

    public function findForAdmin(int $reviewId): ?Review
    {
        return Review::query()->with(['ad', 'user'])->find($reviewId);
    }

    public function findForUpdate(int $reviewId): ?Review
    {
        return Review::query()->with(['ad', 'user'])->lockForUpdate()->find($reviewId);
    }

    public function paginateForAdmin(array $filters, int $perPage): LengthAwarePaginator
    {
        return Review::query()
            ->with(['ad', 'user'])
            ->whereNotNull('ad_id')
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['ad_id'] ?? null, fn ($query, int $adId) => $query->where('ad_id', $adId))
            ->when($filters['from'] ?? null, fn ($query, string $from) => $query->where('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, string $to) => $query->where('created_at', '<=', $to))
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate($perPage);
    }

    public function paginateApproved(int $adId, int $perPage): LengthAwarePaginator
    {
        return Review::query()
            ->with('user:id,name')
            ->where('ad_id', $adId)
            ->where('status', ReviewStatus::Approved->value)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function adNumbers(int $adId): array
    {
        $row = Review::query()
            ->where('ad_id', $adId)
            ->where('status', ReviewStatus::Approved->value)
            ->selectRaw('COUNT(*) AS total, SUM(ad_stars >= 4) AS good, AVG(ad_stars) AS average')
            ->toBase()
            ->first();

        return [
            'review_count' => (int) ($row->total ?? 0),
            'good_review_count' => (int) ($row->good ?? 0),
            'rating_average' => round((float) ($row->average ?? 0), 2),
        ];
    }

    public function refreshAdvertiserRating(int $advertiserId): void
    {
        $row = Review::query()
            ->where('advertiser_id', $advertiserId)
            ->where('status', ReviewStatus::Approved->value)
            ->whereNotNull('advertiser_stars')
            ->selectRaw('COUNT(*) AS total, AVG(advertiser_stars) AS average')
            ->toBase()
            ->first();

        AdvertiserRating::query()->updateOrCreate(
            ['advertiser_id' => $advertiserId],
            ['count' => (int) ($row->total ?? 0), 'average' => round((float) ($row->average ?? 0), 2)],
        );
    }

    public function advertiserRating(int $advertiserId): array
    {
        $rating = AdvertiserRating::query()->find($advertiserId);

        return ['average' => (float) ($rating->average ?? 0), 'count' => (int) ($rating->count ?? 0)];
    }

    public function clearPurgedAds(): void
    {
        Review::query()
            ->whereNull('ad_id')
            ->where(fn ($query) => $query->whereNotNull('ad_stars')->orWhereNotNull('comment'))
            ->update(['ad_stars' => null, 'comment' => null]);
    }
}
