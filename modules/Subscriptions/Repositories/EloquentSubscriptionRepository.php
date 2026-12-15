<?php

namespace Modules\Subscriptions\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Subscriptions\Models\Subscription;

class EloquentSubscriptionRepository implements SubscriptionRepository
{
    public function create(array $attributes): Subscription
    {
        return Subscription::create($attributes);
    }

    public function forUser(int $userId): Collection
    {
        return Subscription::query()->where('user_id', $userId)->orderByDesc('id')->get();
    }
}
