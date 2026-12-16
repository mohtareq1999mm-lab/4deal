<?php

namespace Tests\Feature\Ads;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Admin\Models\Admin;
use Modules\Ads\Models\Ad;
use Modules\Ads\Services\AllowanceService;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Services\CategoryTree;
use Modules\Catalog\Services\MediaRules;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Locations\Models\Location;
use Modules\Locations\Services\LocationTree;
use Modules\Subscriptions\Enums\SubscriptionSource;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Models\Package;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Notifications\SubscriptionStartedNotification;
use Modules\Subscriptions\Services\SubscriptionService;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * TC-E4-04-02, 05, 06, 09, TC-E4-05-02, TC-E4-02-05, TC-E4-02-09, TC-E4-03-03: a paid ad in a subscription, from
 * `POST /api/v1/ads` with `subscription_id` to its approval.
 */
class PaidAdTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    private Location $area;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        $this->artisan('permissions:sync')->assertSuccessful();
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(12, 0));

        $main = Category::factory()->create();
        $this->category = Category::factory()->childOf($main)->create();
        CategoryField::factory()->for($main)->ofType('images')->system()->create(['settings' => ['max_files' => 3, 'max_size_mb' => 1]]);
        app(CategoryTree::class)->forget();

        $this->area = Location::factory()->areaOf(Location::factory()->create())->create();
        app(LocationTree::class)->forget();
        $this->user = $this->as(User::factory()->create(['status' => UserStatus::Active]));
    }

    private function as(User|Admin $subject): User|Admin
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withToken(JWTAuth::fromUser($subject));

        return $subject;
    }

    private function asReviewer(): void
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions(['ads.review']);
        $this->as(Admin::factory()->create()->assignRole($role));
    }

    /**
     * @param  array<string, mixed>  $package
     */
    private function purchase(array $package = [], ?User $owner = null): Subscription
    {
        return app(SubscriptionService::class)->grant($owner ?? $this->user, Package::factory()->create($package + ['ads_count' => 2, 'period_days' => 30]), SubscriptionSource::Purchase);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createAd(Subscription $subscription, array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/ads', $overrides + [
            'category_id' => $this->category->id,
            'subscription_id' => $subscription->id,
            'title' => 'عنوان الإعلان المدفوع',
            'description' => 'وصف الإعلان.',
            'price' => 100,
            'area_id' => $this->area->id,
            'phone' => '01001234567',
            'show_phone' => true,
            'show_whatsapp' => false,
            'values' => [],
            'gallery' => [],
        ]);
    }

    public function test_a_paid_ad_takes_the_lowest_place_and_no_free_slot(): void
    {
        $subscription = $this->purchase();

        $first = $this->createAd($subscription)->assertCreated()
            ->assertJsonPath('data.source', 'subscription')
            ->assertJsonPath('data.subscription_id', $subscription->id)
            ->assertJsonPath('data.subscription_position', 1)
            ->assertJsonPath('data.status', 'pending');
        $this->createAd($subscription)->assertCreated()->assertJsonPath('data.subscription_position', 2);

        $this->assertSame(0, app(AllowanceService::class)->heldSlots($this->user));
        $this->assertSame('subscription', Ad::query()->findOrFail($first->json('data.id'))->source);
    }

    public function test_a_full_subscription_refuses_with_409_no_ads_left(): void
    {
        $subscription = $this->purchase(['ads_count' => 1]);
        $this->createAd($subscription)->assertCreated();

        $this->createAd($subscription)->assertStatus(409)->assertJsonPath('code', 'subscriptions.no_ads_left');
        $this->assertSame(1, Ad::query()->count());
    }

    public function test_t_c_e4_04_05_gift_takes_no_ad_before_its_start_with_409(): void
    {
        $gift = app(SubscriptionService::class)->grant($this->user, Package::factory()->create(), SubscriptionSource::AdminGift, now()->addDays(5), now()->addDays(35));

        $this->createAd($gift)->assertStatus(409)->assertJsonPath('code', 'subscriptions.not_started');
        $this->assertSame(0, Ad::query()->count());
    }

    public function test_an_ended_subscription_refuses_with_409_ended(): void
    {
        $ended = Subscription::factory()->create(['user_id' => $this->user->id, 'status' => SubscriptionStatus::Ended, 'starts_at' => now()->subDays(40), 'ends_at' => now()->subDay()]);

        $this->createAd($ended)->assertStatus(409)->assertJsonPath('code', 'subscriptions.ended');
    }

    public function test_another_users_or_an_unknown_subscription_is_404(): void
    {
        $other = $this->purchase([], User::factory()->create());

        $this->createAd($other)->assertNotFound();
        $this->createAd($other, ['subscription_id' => 999999])->assertNotFound();
    }

    public function test_t_c_e4_04_09_user_holds_several_subscriptions_with_separate_counts(): void
    {
        $one = $this->purchase(['ads_count' => 1]);
        $two = $this->purchase(['ads_count' => 3]);

        $this->createAd($one)->assertCreated()->assertJsonPath('data.subscription_position', 1);
        $this->createAd($two)->assertCreated()->assertJsonPath('data.subscription_position', 1);
        $this->createAd($two)->assertCreated()->assertJsonPath('data.subscription_position', 2);
        $this->createAd($one)->assertStatus(409);

        $cards = $this->getJson('/api/v1/me/subscriptions')->assertOk()->json('data.subscriptions');
        $used = collect($cards)->pluck('ads_used', 'id');
        $this->assertEquals([$one->id => 1, $two->id => 2], $used->all());
    }

    public function test_a_free_ad_and_a_paid_ad_do_not_affect_each_others_counts(): void
    {
        $subscription = $this->purchase(['ads_count' => 1]);
        $this->createAd($subscription)->assertCreated();
        $this->createAd($subscription, ['subscription_id' => null])->assertCreated()->assertJsonPath('data.source', 'free')->assertJsonPath('data.subscription_position', null);

        $this->assertSame(1, app(AllowanceService::class)->heldSlots($this->user));
        $this->assertSame(1, $subscription->ads()->whereNotNull('subscription_position')->count());
    }

    public function test_t_c_e4_05_02_rejection_and_delete_before_approval_give_the_place_back(): void
    {
        $subscription = $this->purchase(['ads_count' => 2]);
        $first = $this->createAd($subscription)->json('data.id');
        $second = $this->createAd($subscription)->json('data.id');

        $this->asReviewer();
        $this->postJson("/api/v1/admin/ads/{$first}/reject", ['reason' => 'الصور غير واضحة'])->assertOk();
        $this->assertNull(Ad::query()->findOrFail($first)->subscription_position);
        $this->assertSame(2, Ad::query()->findOrFail($second)->subscription_position);

        $this->as($this->user);
        $third = $this->createAd($subscription)->assertCreated()->assertJsonPath('data.subscription_position', 1)->json('data.id');
        $this->createAd($subscription)->assertStatus(409);

        $this->deleteJson("/api/v1/me/ads/{$third}")->assertOk();
        $this->assertNull(Ad::withTrashed()->findOrFail($third)->subscription_position);
        $this->createAd($subscription)->assertCreated()->assertJsonPath('data.subscription_position', 1);
    }

    public function test_t_c_e4_04_06_paid_ad_expires_at_is_the_subscription_end(): void
    {
        $subscription = Subscription::factory()->active()->create(['user_id' => $this->user->id, 'ads_count' => 2, 'ends_at' => now()->addDays(10)->setTime(23, 59, 59)]);
        $adId = $this->createAd($subscription)->assertCreated()->json('data.id');

        $this->asReviewer();
        $this->postJson("/api/v1/admin/ads/{$adId}/approve")->assertOk();

        $ad = Ad::query()->findOrFail($adId);
        $this->assertSame('live', $ad->status->value);
        $this->assertEquals($subscription->refresh()->ends_at, $ad->expires_at);
    }

    public function test_t_c_e4_04_02_purchase_starts_when_its_first_ad_is_published(): void
    {
        Notification::fake();
        $subscription = $this->purchase(['period_days' => 30]);
        $first = $this->createAd($subscription)->json('data.id');
        $second = $this->createAd($subscription)->json('data.id');
        $this->assertSame(SubscriptionStatus::Approved, $subscription->refresh()->status);
        $this->assertNull($subscription->starts_at);

        $this->asReviewer();
        $this->postJson("/api/v1/admin/ads/{$first}/approve")->assertOk();

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertEquals(now(), $subscription->starts_at);
        // 20 Dec + 30 days = 19 Jan; the end is the last second of that Cairo day (D4).
        $this->assertSame('2027-01-19 23:59:59', $subscription->ends_at->setTimezone('Africa/Cairo')->format('Y-m-d H:i:s'));
        $this->assertEquals($subscription->ends_at, Ad::query()->findOrFail($first)->expires_at);
        Notification::assertSentTo($this->user, SubscriptionStartedNotification::class);

        $this->travel(5)->minutes();
        $this->postJson("/api/v1/admin/ads/{$second}/approve")->assertOk();
        $this->assertEquals($subscription->ends_at, Ad::query()->findOrFail($second)->expires_at);
        $this->assertEquals($subscription->starts_at, $subscription->refresh()->starts_at);
    }

    public function test_t_c_e4_03_03_subscription_that_unlocks_the_category_can_post(): void
    {
        $restrictedParent = Category::factory()->create(['restricted' => true]);
        $leaf = Category::factory()->childOf($restrictedParent)->create();
        app(CategoryTree::class)->forget();
        $unlocking = $this->purchase(['unlocked_category_ids' => [$restrictedParent->id]]);
        $other = $this->purchase(['unlocked_category_ids' => []]);

        $this->createAd($other, ['category_id' => $leaf->id])->assertStatus(422)->assertJsonPath('code', 'catalog.category_not_postable');
        $this->createAd($unlocking, ['category_id' => $leaf->id])->assertCreated()->assertJsonPath('data.category.id', $leaf->id);
    }

    public function test_t_c_e4_02_05_unlocked_category_covers_its_subtree(): void
    {
        $top = Category::factory()->create(['restricted' => true]);
        $middle = Category::factory()->childOf($top)->create();
        $leaf = Category::factory()->childOf($middle)->create();
        app(CategoryTree::class)->forget();
        $unlocksMiddle = $this->purchase(['unlocked_category_ids' => [$middle->id]]);
        $unlocksLeafOnly = $this->purchase(['unlocked_category_ids' => [$leaf->id + 1000]]);

        $this->createAd($unlocksMiddle, ['category_id' => $leaf->id])->assertCreated();
        $this->createAd($unlocksLeafOnly, ['category_id' => $leaf->id])->assertStatus(422);
    }

    public function test_t_c_e4_02_09_size_limit_still_comes_from_category_or_settings(): void
    {
        $subscription = $this->purchase(['max_images_per_ad' => 9]);
        $rules = app(MediaRules::class);
        $settings = $rules->withCap('images', ['max_files' => 3, 'max_size_mb' => 1], $subscription->mediaCaps(1));

        $this->assertSame(9, $rules->limits('images', $settings)['max_files']);
        $this->assertSame(1, $rules->limits('images', $settings)['max_size_mb']);
    }
}
