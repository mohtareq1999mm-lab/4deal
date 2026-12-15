<?php

namespace Modules\Subscriptions\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Ads\Models\Ad;
use Modules\Subscriptions\Models\Subscription;

class EloquentSubscriptionRepository implements SubscriptionRepository
{
    public function create(array $attributes): Subscription
    {
        return Subscription::create($attributes);
    }

    public function forUser(int $userId): Collection
    {
        return Subscription::query()->withCount([
            'ads as ads_used' => fn ($ads) => $ads->whereNotNull('subscription_position'),
            'ads as home_page_used' => fn ($ads) => $ads->where('show_on_home_page', true),
        ])->where('user_id', $userId)->orderByDesc('id')->get();
    }

    public function findOwned(int $userId, int $subscriptionId): ?Subscription
    {
        return Subscription::query()->where('user_id', $userId)->find($subscriptionId);
    }

    public function findForUpdate(int $subscriptionId): ?Subscription
    {
        return Subscription::query()->lockForUpdate()->find($subscriptionId);
    }

    public function takenPositions(int $subscriptionId): array
    {
        return Ad::withTrashed()->where('subscription_id', $subscriptionId)->whereNotNull('subscription_position')->pluck('subscription_position')->map(fn ($position): int => (int) $position)->all();
    }

    public function homePageUsed(int $subscriptionId): int
    {
        return Ad::query()->where('subscription_id', $subscriptionId)->where('show_on_home_page', true)->count();
    }

    public function update(Subscription $subscription, array $attributes): Subscription
    {
        $subscription->update($attributes);

        return $subscription;
    }
}
