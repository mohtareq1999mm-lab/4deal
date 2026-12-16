<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Services\CategoryTree;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Locations\Models\Location;
use Modules\Locations\Services\LocationTree;
use Modules\Subscriptions\Enums\SubscriptionSource;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Models\Package;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Notifications\SubscriptionAdsNotification;
use Modules\Subscriptions\Services\SubscriptionService;

/**
 * One owner with ended subscriptions, stopped ads and a valid category, for the E4-09 tests (grace, returns, choice).
 */
trait BuildsStoppedAds
{
    private Category $category;

    private Location $area;

    private User $user;

    protected function setUpStoppedAds(): void
    {
        Storage::fake('media');
        $this->artisan('permissions:sync')->assertSuccessful();

        $main = Category::factory()->create();
        $this->category = Category::factory()->childOf($main)->create();
        CategoryField::factory()->for($main)->ofType('images')->system()->create(['settings' => ['max_files' => 3, 'max_size_mb' => 1]]);
        app(CategoryTree::class)->forget();

        $this->area = Location::factory()->areaOf(Location::factory()->create())->create();
        app(LocationTree::class)->forget();
        $this->user = User::factory()->create(['status' => UserStatus::Active]);
    }

    private function endedSubscription(int $adsCount = 3): Subscription
    {
        return Subscription::factory()->create([
            'user_id' => $this->user->id,
            'status' => SubscriptionStatus::Ended,
            'ads_count' => $adsCount,
            'starts_at' => now()->subDays(40),
            'ends_at' => now()->subDay(),
        ]);
    }

    /**
     * An ad the end of its subscription stopped: expired, `stopped_at` set, its place still held.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function stoppedAd(Subscription $ended, int $position, int $publishedDaysAgo, array $attributes = []): Ad
    {
        return Ad::factory()->expired()->inSubscription($ended, $position)->create($attributes + [
            'category_id' => $this->category->id,
            'area_id' => $this->area->id,
            'published_at' => now()->subDays($publishedDaysAgo),
            'expires_at' => $ended->ends_at,
            'stopped_at' => $ended->ends_at,
        ]);
    }

    /**
     * A pending ad that waits outside the queue because its subscription ended.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function waitingAd(Subscription $ended, int $position, int $submittedDaysAgo, array $attributes = []): Ad
    {
        return Ad::factory()->pending()->inSubscription($ended, $position)->create($attributes + [
            'category_id' => $this->category->id,
            'area_id' => $this->area->id,
            'submitted_at' => now()->subDays($submittedDaysAgo),
            'stopped_at' => $ended->ends_at,
        ]);
    }

    /**
     * A running gift: the new grant that brings the stopped ads back.
     */
    private function grantRunning(int $adsCount): Subscription
    {
        return DB::transaction(fn (): Subscription => app(SubscriptionService::class)->grant(
            $this->user,
            Package::factory()->create(['ads_count' => $adsCount, 'period_days' => 30]),
            SubscriptionSource::AdminGift,
            now()->subHour(),
            now()->addDays(30),
        ));
    }

    /**
     * The events of the E4-09 notifications sent to the owner so far, in order.
     *
     * @return list<string>
     */
    private function adsEvents(): array
    {
        return Notification::sent($this->user, SubscriptionAdsNotification::class)->map(fn (SubscriptionAdsNotification $notification): string => $notification->event)->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function lastParams(string $event): array
    {
        return Notification::sent($this->user, SubscriptionAdsNotification::class)->last(fn (SubscriptionAdsNotification $notification): bool => $notification->event === $event)->params;
    }

    private function statusOf(Ad $ad): AdStatus
    {
        return Ad::withTrashed()->findOrFail($ad->id)->status;
    }
}
