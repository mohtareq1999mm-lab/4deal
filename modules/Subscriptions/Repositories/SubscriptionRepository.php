<?php

namespace Modules\Subscriptions\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Subscriptions\Models\Subscription;

interface SubscriptionRepository
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Subscription;

    /**
     * A user's subscriptions, newest first.
     *
     * @return Collection<int, Subscription>
     */
    public function forUser(int $userId): Collection;
}
