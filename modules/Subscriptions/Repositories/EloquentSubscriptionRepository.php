<?php

namespace Modules\Subscriptions\Repositories;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Subscriptions\Enums\SubscriptionSource;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Models\Package;
use Modules\Subscriptions\Models\Subscription;

class EloquentSubscriptionRepository implements SubscriptionRepository
{
    public function create(array $attributes): Subscription
    {
        return Subscription::create($attributes);
    }

    public function copiedTerms(Package|array $source): array
    {
        if ($source instanceof Package) {
            $source = ['name' => $source->getTranslations('name')] + $source->only(Subscription::COPIED_FIELDS);
        }

        return Arr::only($source, Subscription::COPIED_FIELDS);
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

    public function setExpiryOfPlacedAds(int $subscriptionId, CarbonInterface $endsAt): void
    {
        Ad::query()->where('subscription_id', $subscriptionId)->whereNotNull('subscription_position')->whereNull('expires_at')
            ->where('status', '!=', AdStatus::Pending->value)->update(['expires_at' => $endsAt->utc()]);
    }

    public function idsDueToStart(CarbonInterface $now, CarbonInterface $grantedBefore): array
    {
        return Subscription::query()
            ->where('status', SubscriptionStatus::Approved->value)
            ->where(fn ($query) => $query
                ->where(fn ($gift) => $gift->where('source', SubscriptionSource::AdminGift->value)->where('starts_at', '<=', $now))
                ->orWhere(fn ($purchase) => $purchase->where('source', SubscriptionSource::Purchase->value)->whereNull('starts_at')->where('created_at', '<', $grantedBefore)))
            ->orderBy('id')
            ->pluck('id')
            ->all();
    }

    public function idsDueToEnd(CarbonInterface $now): array
    {
        return Subscription::query()->where('status', SubscriptionStatus::Active->value)->where('ends_at', '<=', $now)->orderBy('id')->pluck('id')->all();
    }

    public function idsEndingBetween(CarbonInterface $now, CarbonInterface $until): array
    {
        return Subscription::query()->where('status', SubscriptionStatus::Active->value)->where('ends_at', '>', $now)->where('ends_at', '<=', $until)->orderBy('id')->pluck('id')->all();
    }

    public function withOpenChoice(): Collection
    {
        return Subscription::query()->whereNotNull('choice_ends_at')->orderBy('id')->get();
    }

    public function find(int $subscriptionId): ?Subscription
    {
        return Subscription::query()->find($subscriptionId);
    }

    public function update(Subscription $subscription, array $attributes): Subscription
    {
        $subscription->update($attributes);

        return $subscription;
    }
}
