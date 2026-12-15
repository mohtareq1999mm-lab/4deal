<?php

namespace Modules\Subscriptions\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use App\Support\Time\BusinessTime;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Admin\Models\Admin;
use Modules\Ads\Services\AllowanceService;
use Modules\Audit\Actions\AuditLogger;
use Modules\Identity\Models\User;
use Modules\Identity\Repositories\UserRepository;
use Modules\Subscriptions\Enums\SubscriptionSource;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Events\SubscriptionGranted;
use Modules\Subscriptions\Models\Package;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Notifications\GiftReceivedNotification;
use Modules\Subscriptions\Notifications\SubscriptionStartedNotification;
use Modules\Subscriptions\Repositories\PackageRepository;
use Modules\Subscriptions\Repositories\SubscriptionRepository;

/**
 * Subscriptions: the one `grant` (the gift now, Epic 5's purchase later), the Admin gift with its preview, and the
 * owner's dashboard. A subscription holds a copy of every package value and right, so a package edit never reaches it.
 */
class SubscriptionService
{
    public function __construct(
        private SubscriptionRepository $subscriptions,
        private PackageRepository $packages,
        private UserRepository $users,
        private AuditLogger $audit,
        private BusinessTime $time,
        private AllowanceService $allowance,
    ) {}

    /**
     * Creates a subscription from a copy of the package. A purchase is `approved` with no dates (the first ad or day 8
     * starts it, #66). A gift needs both dates: `approved` before its start, `active` from it. Call inside a transaction.
     */
    public function grant(User $user, Package $package, SubscriptionSource $source, ?CarbonInterface $startsAt = null, ?CarbonInterface $endsAt = null): Subscription
    {
        if ($source === SubscriptionSource::AdminGift && ($startsAt === null || $endsAt === null)) {
            throw new InvalidArgumentException('A gift needs a start and an end.');
        }

        $package = $this->packages->findForUpdate($package->id) ?? $package;
        $isRunning = $source === SubscriptionSource::AdminGift && $startsAt <= now();

        $subscription = $this->subscriptions->create([
            'user_id' => $user->id,
            'package_id' => $package->id,
            'source' => $source,
            'status' => $isRunning ? SubscriptionStatus::Active : SubscriptionStatus::Approved,
            'starts_at' => $startsAt?->utc(),
            'ends_at' => $endsAt?->utc(),
            'name' => $package->getTranslations('name'),
        ] + $package->only(['price', 'ads_count', 'period_days', 'home_page_slots', 'top_of_category', 'related_ads', 'unlocked_category_ids', 'max_images_per_ad', 'max_videos_per_ad', 'ad_limits']));
        SubscriptionGranted::dispatch($subscription);

        return $subscription;
    }

    /**
     * The places of the subscription no ad holds, lowest first.
     *
     * @return list<int>
     */
    public function freePositions(Subscription $subscription): array
    {
        return $subscription->ads_count > 0 ? array_values(array_diff(range(1, $subscription->ads_count), $this->subscriptions->takenPositions($subscription->id))) : [];
    }

    /**
     * Opens the owner's choice window (D18) that ends at `$endsAt`.
     */
    public function openChoice(Subscription $subscription, CarbonInterface $endsAt): Subscription
    {
        return $this->subscriptions->update($subscription, ['choice_ends_at' => $endsAt->utc()]);
    }

    public function closeChoice(Subscription $subscription): Subscription
    {
        return $this->subscriptions->update($subscription, ['choice_ends_at' => null]);
    }

    /**
     * Subscriptions whose choice window is open, oldest first.
     *
     * @return Collection<int, Subscription>
     */
    public function withOpenChoice(): Collection
    {
        return $this->subscriptions->withOpenChoice();
    }

    /**
     * The subscription a new paid ad is posted in (D6): the user's own, started and not ended. Cheap checks before the
     * content is validated; `claimPlace` repeats them under the lock.
     *
     * @throws ApiException 404 another user's or an unknown subscription; 409 `subscriptions.not_started`, `subscriptions.ended`
     */
    public function findForNewAd(User $user, int $subscriptionId): Subscription
    {
        $subscription = $this->subscriptions->findOwned($user->id, $subscriptionId) ?? throw new ApiException(ErrorCode::NotFound);
        $this->assertTakesAds($subscription);

        return $subscription;
    }

    /**
     * Takes the lowest free place of the subscription for a new ad (D3). Call inside the ad-write transaction: the
     * subscription row is locked, so parallel creates never place more ads than `ads_count`.
     *
     * @return array{0: Subscription, 1: int} The locked subscription and the place.
     *
     * @throws ApiException 404, 409 `subscriptions.not_started`, `subscriptions.ended`, `subscriptions.no_ads_left`
     */
    public function claimPlace(User $user, int $subscriptionId): array
    {
        $subscription = $this->subscriptions->findForUpdate($subscriptionId);

        if ($subscription === null || $subscription->user_id !== $user->id) {
            throw new ApiException(ErrorCode::NotFound);
        }

        $this->assertTakesAds($subscription);
        $position = $this->lowestFreePosition($subscription);

        return [$subscription, $position ?? throw new ApiException(ErrorCode::SubscriptionsNoAdsLeft)];
    }

    /**
     * The place the next ad would get, or null when the subscription is full. Read without a lock: it only picks the
     * media limits to validate against.
     */
    public function nextPosition(Subscription $subscription): ?int
    {
        return $this->lowestFreePosition($subscription);
    }

    /**
     * The end of a subscription that starts at `$start`: the end of the Cairo day `period_days` later (D4).
     */
    public function endFor(CarbonInterface $start, int $periodDays): CarbonInterface
    {
        return $this->time->endOfDay($this->time->startOfDay($start)->addDays($periodDays))->utc();
    }

    /**
     * The first published ad starts an `approved` purchase now (D4); a running subscription is left alone. Call inside
     * the approval transaction with the subscription locked.
     */
    public function startOnFirstPublication(Subscription $subscription): Subscription
    {
        return $subscription->starts_at === null ? $this->start($subscription, now()) : $subscription;
    }

    /**
     * Starts an `approved` subscription and tells the owner. A purchase (no dates yet) runs from `$startsAt`; a gift
     * keeps the dates the Admin set. The first ad, the day-8 start and the gift start all come through here (D4).
     */
    public function start(Subscription $subscription, CarbonInterface $startsAt): Subscription
    {
        if ($subscription->status !== SubscriptionStatus::Approved) {
            return $subscription;
        }

        $subscription = $this->subscriptions->update($subscription, ['status' => SubscriptionStatus::Active] + ($subscription->starts_at === null ? [
            'starts_at' => $startsAt->utc(),
            'ends_at' => $this->endFor($startsAt, $subscription->period_days),
        ] : []));
        $subscription->user->notify(new SubscriptionStartedNotification($subscription->name, $subscription->endsOn() ?? ''));

        return $subscription;
    }

    /**
     * Locks a subscription row; call inside a transaction.
     *
     * @throws ApiException 404
     */
    public function lock(int $subscriptionId): Subscription
    {
        return $this->subscriptions->findForUpdate($subscriptionId) ?? throw new ApiException(ErrorCode::NotFound);
    }

    /**
     * Locks a subscription for the approval of one of its ads; call inside a transaction.
     *
     * @throws ApiException 404, 409 `subscriptions.ended` (D15: an ad of an ended subscription cannot be approved)
     */
    public function lockForApproval(int $subscriptionId): Subscription
    {
        $subscription = $this->lock($subscriptionId);

        if ($subscription->status === SubscriptionStatus::Ended || ($subscription->ends_at !== null && $subscription->ends_at->isPast())) {
            throw new ApiException(ErrorCode::SubscriptionsEnded);
        }

        return $subscription;
    }

    /**
     * Places not held by an ad (deleted ads included).
     */
    public function placesLeft(Subscription $subscription): int
    {
        return max(0, $subscription->ads_count - count($this->subscriptions->takenPositions($subscription->id)));
    }

    /**
     * True while the subscription has not ended and has a free place: the free resubmit of a rejected ad is allowed
     * only when this is false (D29). Read without a lock.
     */
    public function hasRoomForAd(Subscription $subscription): bool
    {
        return ! $this->hasEnded($subscription) && $this->lowestFreePosition($subscription) !== null;
    }

    private function hasEnded(Subscription $subscription): bool
    {
        return $subscription->status === SubscriptionStatus::Ended || ($subscription->ends_at !== null && $subscription->ends_at->isPast());
    }

    /**
     * Checks that one more of the subscription's ads may go on the home page (D21). Locks the subscription, so two
     * parallel switches never pass the limit. Call inside a transaction.
     *
     * @throws ApiException 409 `subscriptions.ended`, `subscriptions.not_started`, `subscriptions.no_home_page_left`
     */
    public function assertHomePageRoom(int $subscriptionId): void
    {
        $subscription = $this->lock($subscriptionId);
        $this->assertTakesAds($subscription);

        if ($this->subscriptions->homePageUsed($subscription->id) >= $subscription->home_page_slots) {
            throw new ApiException(ErrorCode::SubscriptionsNoHomePageLeft);
        }
    }

    /**
     * @throws ApiException
     */
    private function assertTakesAds(Subscription $subscription): void
    {
        if ($this->hasEnded($subscription)) {
            throw new ApiException(ErrorCode::SubscriptionsEnded);
        }

        if ($subscription->starts_at !== null && $subscription->starts_at->isFuture()) {
            throw new ApiException(ErrorCode::SubscriptionsNotStarted);
        }
    }

    private function lowestFreePosition(Subscription $subscription): ?int
    {
        $taken = $this->subscriptions->takenPositions($subscription->id);
        $free = array_diff(range(1, max(1, $subscription->ads_count)), $taken);

        return $subscription->ads_count > 0 && $free !== [] ? min($free) : null;
    }

    /**
     * What the Admin confirms before a gift: the user, the package and the dates. Writes nothing.
     *
     * @return array{user: User, package: Package, start_date: string, end_date: string}
     */
    public function previewGift(int $userId, int $packageId, string $startDate, string $endDate): array
    {
        return ['user' => $this->users->find($userId), 'package' => $this->packages->find($packageId), 'start_date' => $startDate, 'end_date' => $endDate];
    }

    /**
     * Gives a package from the Admin's start day to the Admin's end day (whole Cairo days). Audited; the user is told
     * in the app and by email after commit.
     */
    public function gift(Admin $actor, int $userId, int $packageId, string $startDate, string $endDate): Subscription
    {
        $user = $this->users->find($userId);
        $startsAt = $this->time->fromCairoDate($startDate)[0];
        $endsAt = $this->time->fromCairoDate($endDate)[1];

        $subscription = DB::transaction(function () use ($actor, $user, $packageId, $startsAt, $endsAt): Subscription {
            $subscription = $this->grant($user, $this->packages->find($packageId), SubscriptionSource::AdminGift, $startsAt, $endsAt);
            $this->audit->log('subscription.gifted', $subscription, new: [
                'user' => $user->id,
                'package' => $subscription->package_id,
                'status' => $subscription->status->value,
                'starts_at' => $startsAt->utc()->toIso8601String(),
                'ends_at' => $endsAt->utc()->toIso8601String(),
            ], actor: $actor);

            return $subscription;
        });

        $user->notify(new GiftReceivedNotification($subscription->name, $subscription->startsOn() ?? '', $subscription->endsOn() ?? ''));

        return $subscription;
    }

    /**
     * @return Collection<int, Subscription>
     */
    public function forUser(int $userId): Collection
    {
        return $this->subscriptions->forUser($this->users->find($userId)->id);
    }

    /**
     * The owner's dashboard: one card per subscription plus the free allowance card (D23).
     *
     * @return array{free_allowance: array<string, mixed>, subscriptions: Collection<int, Subscription>}
     */
    public function dashboard(User $user): array
    {
        return ['free_allowance' => $this->allowance->summary($user), 'subscriptions' => $this->subscriptions->forUser($user->id)];
    }
}
