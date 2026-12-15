<?php

namespace Modules\Subscriptions\Services;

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
use Modules\Subscriptions\Models\Package;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Notifications\GiftReceivedNotification;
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

        return $this->subscriptions->create([
            'user_id' => $user->id,
            'package_id' => $package->id,
            'source' => $source,
            'status' => $isRunning ? SubscriptionStatus::Active : SubscriptionStatus::Approved,
            'starts_at' => $startsAt?->utc(),
            'ends_at' => $endsAt?->utc(),
            'name' => $package->getTranslations('name'),
        ] + $package->only(['price', 'ads_count', 'period_days', 'home_page_slots', 'top_of_category', 'related_ads', 'unlocked_category_ids', 'max_images_per_ad', 'max_videos_per_ad', 'ad_limits']));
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
