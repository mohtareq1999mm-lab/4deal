<?php

namespace Tests\Integration\Subscriptions;

use App\Support\Api\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\Admin\Models\Admin;
use Modules\Ads\Models\Ad;
use Modules\Ads\Services\AdReviewService;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Services\CategoryFieldValidator;
use Modules\Catalog\Services\CategoryTree;
use Modules\Identity\Models\User;
use Modules\Settings\Settings;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Repositories\SubscriptionRepository;
use Modules\Subscriptions\Services\SubscriptionService;
use Tests\TestCase;

/**
 * TC-E4-05-01, 03, 04 (places and remaining ads), TC-E4-04-04, 08 (the end date, places kept) and TC-E4-02-06 to 08
 * (media limit order for a paid ad).
 */
class PaidAdPlacementTest extends TestCase
{
    use RefreshDatabase;

    private function subscription(int $adsCount = 3): Subscription
    {
        return Subscription::factory()->active()->create(['user_id' => User::factory(), 'ads_count' => $adsCount]);
    }

    private function adsUsed(Subscription $subscription): int
    {
        return (int) app(SubscriptionRepository::class)->forUser($subscription->user_id)->firstWhere('id', $subscription->id)->ads_used;
    }

    public function test_t_c_e4_05_01_remaining_counts_pending_live_paused_suspended_and_expired_in_grace(): void
    {
        $subscription = $this->subscription(10);

        foreach (['pending', 'live', 'paused', 'suspended', 'expired'] as $position => $state) {
            Ad::factory()->{$state}()->inSubscription($subscription, $position + 1)->create();
        }

        Ad::factory()->rejected()->inSubscription($subscription, 6)->create(['subscription_position' => null]);
        Ad::factory()->pending()->inSubscription($subscription, 7)->create(['subscription_position' => null, 'deleted_at' => now()]);

        $this->assertSame(5, $this->adsUsed($subscription));
        $this->assertSame(5, $subscription->ads_count - $this->adsUsed($subscription));
    }

    public function test_t_c_e4_05_03_parallel_creates_never_exceed_ads_count(): void
    {
        // One PHPUnit process cannot race two requests inside RefreshDatabase's transaction, so this proves the
        // mechanism: the subscription row is locked (FOR UPDATE) before the taken places are read, and a full
        // subscription refuses.
        $subscription = $this->subscription(1);
        DB::enableQueryLog();
        DB::flushQueryLog();

        [, $position] = DB::transaction(fn () => app(SubscriptionService::class)->claimPlace($subscription->user, $subscription->id));
        $queries = collect(DB::getQueryLog())->pluck('query')->map(fn (string $sql): string => strtolower($sql))->values();
        $lock = $queries->search(fn (string $sql): bool => str_contains($sql, 'from `subscriptions`') && str_contains($sql, 'for update'));
        $taken = $queries->search(fn (string $sql): bool => str_contains($sql, 'from `ads`'));

        $this->assertSame(1, $position);
        $this->assertIsInt($lock);
        $this->assertIsInt($taken);
        $this->assertLessThan($taken, $lock);

        Ad::factory()->inSubscription($subscription, 1)->create();
        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('subscriptions.no_ads_left');
        DB::transaction(fn () => app(SubscriptionService::class)->claimPlace($subscription->user, $subscription->id));
    }

    public function test_t_c_e4_05_04_positions_stay_stable_after_a_rejection(): void
    {
        $subscription = $this->subscription(3);
        $ads = collect([1, 2, 3])->map(fn (int $position): Ad => Ad::factory()->inSubscription($subscription, $position)->create());

        app(AdReviewService::class)->reject(Admin::factory()->create(), $ads[1]->id, 'مرفوض');

        $this->assertSame([1, null, 3], $ads->map(fn (Ad $ad): ?int => $ad->fresh()->subscription_position)->all());
        [, $next] = DB::transaction(fn () => app(SubscriptionService::class)->claimPlace($subscription->user, $subscription->id));
        $this->assertSame(2, $next);
    }

    public function test_t_c_e4_04_04_end_is_the_end_of_the_cairo_day_period_days_after_start(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 17)->setTime(0, 0, 0)->shiftTimezone('Africa/Cairo'));

        $end = app(SubscriptionService::class)->endFor(now(), 30);

        $this->assertSame('2027-02-16 23:59:59', $end->setTimezone('Africa/Cairo')->format('Y-m-d H:i:s'));
    }

    public function test_t_c_e4_04_08_paused_and_suspended_paid_ads_keep_their_place_until_the_end(): void
    {
        $subscription = $this->subscription(2);
        Ad::factory()->paused()->inSubscription($subscription, 1)->create();
        Ad::factory()->suspended()->inSubscription($subscription, 2)->create();

        $this->assertSame(2, $this->adsUsed($subscription));
        $this->expectException(ApiException::class);
        DB::transaction(fn () => app(SubscriptionService::class)->claimPlace($subscription->user, $subscription->id));
    }

    /**
     * @return array{0: Category, 1: Subscription}
     */
    private function galleryCategory(?int $fieldMax, array $subscription): array
    {
        $main = Category::factory()->create();
        CategoryField::factory()->for($main)->ofType('images')->system()->create(['settings' => $fieldMax === null ? [] : ['max_files' => $fieldMax]]);
        app(CategoryTree::class)->forget();

        return [Category::factory()->childOf($main)->create(), Subscription::factory()->create($subscription)];
    }

    private function allows(Category $category, int $count, ?array $caps): bool
    {
        $rules = app(CategoryFieldValidator::class)->galleryRules($category, caps: $caps);

        return Validator::make(['gallery' => range(1, $count)], $rules)->passes();
    }

    public function test_t_c_e4_02_06_ad_number_limit_wins_over_package_default(): void
    {
        [$category, $subscription] = $this->galleryCategory(3, ['max_images_per_ad' => 5, 'ad_limits' => [['ad_number' => 2, 'max_images_per_ad' => 2, 'max_videos_per_ad' => null]]]);

        $this->assertTrue($this->allows($category, 2, $subscription->mediaCaps(2)));
        $this->assertFalse($this->allows($category, 3, $subscription->mediaCaps(2)), 'ad number 2 is capped at 2');
        $this->assertTrue($this->allows($category, 5, $subscription->mediaCaps(1)), 'ad number 1 has no entry: the package default');
    }

    public function test_t_c_e4_02_07_package_default_wins_over_category_field_and_settings(): void
    {
        [$category, $subscription] = $this->galleryCategory(3, ['max_images_per_ad' => 4]);
        $this->assertTrue($this->allows($category, 4, $subscription->mediaCaps(1)), 'the package default beats the category field');
        $this->assertFalse($this->allows($category, 5, $subscription->mediaCaps(1)));

        [$bare, $noDefault] = $this->galleryCategory(null, ['max_images_per_ad' => null]);
        $settingsDefault = (int) app(Settings::class)->get('default_max_images_per_ad');
        $this->assertSame([null, null], array_values($noDefault->mediaCaps(1)), 'no package limit falls through');
        $this->assertTrue($this->allows($bare, $settingsDefault, $noDefault->mediaCaps(1)), 'and the settings default decides');
        $this->assertFalse($this->allows($bare, $settingsDefault + 1, $noDefault->mediaCaps(1)));
    }

    public function test_t_c_e4_02_08_free_ad_keeps_category_then_settings_limits(): void
    {
        [$category] = $this->galleryCategory(3, []);

        $this->assertTrue($this->allows($category, 3, null));
        $this->assertFalse($this->allows($category, 4, null));
    }
}
