<?php

namespace Modules\Subscriptions\Repositories;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Modules\Subscriptions\Models\Package;
use Modules\Subscriptions\Models\Subscription;

interface SubscriptionRepository
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Subscription;

    /**
     * The values a subscription copies (Subscription::COPIED_FIELDS), from a package or from frozen terms.
     *
     * @param  Package|array<string, mixed>  $source
     * @return array<string, mixed>
     */
    public function copiedTerms(Package|array $source): array;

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
     * Gives the subscription's end to every placed, not pending ad that has no `expires_at` yet (a paused ad placed
     * before the subscription started). Pending ads get theirs at approval.
     */
    public function setExpiryOfPlacedAds(int $subscriptionId, CarbonInterface $endsAt): void;

    /**
     * Ids of `approved` subscriptions whose start has come: a gift whose start date passed, or a purchase with no start
     * yet that was granted before `$grantedBefore` (day 8 reached, D4).
     *
     * @return list<int>
     */
    public function idsDueToStart(CarbonInterface $now, CarbonInterface $grantedBefore): array;

    /**
     * Ids of `active` subscriptions whose `ends_at` is at or before `$now`.
     *
     * @return list<int>
     */
    public function idsDueToEnd(CarbonInterface $now): array;

    /**
     * Ids of `active` subscriptions that end after `$now` and no later than `$until`: the ones a reminder may be due for.
     *
     * @return list<int>
     */
    public function idsEndingBetween(CarbonInterface $now, CarbonInterface $until): array;

    /**
     * Subscriptions whose choice window is open (D18), oldest first.
     *
     * @return Collection<int, Subscription>
     */
    public function withOpenChoice(): Collection;

    public function find(int $subscriptionId): ?Subscription;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Subscription $subscription, array $attributes): Subscription;
}
