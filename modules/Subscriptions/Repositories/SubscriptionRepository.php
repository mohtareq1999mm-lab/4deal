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

    public function findOwned(int $userId, int $subscriptionId): ?Subscription;

    /**
     * Locks the subscription row; call inside a transaction.
     */
    public function findForUpdate(int $subscriptionId): ?Subscription;

    /**
     * The places of the subscription that an ad holds, deleted ads included (the unique index counts them).
     *
     * @return list<int>
     */
    public function takenPositions(int $subscriptionId): array;

    /**
     * The ads of the subscription that are on the home page now.
     */
    public function homePageUsed(int $subscriptionId): int;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Subscription $subscription, array $attributes): Subscription;
}
