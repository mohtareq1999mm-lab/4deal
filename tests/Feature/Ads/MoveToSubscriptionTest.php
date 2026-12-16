<?php

namespace Tests\Feature\Ads;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Admin\Models\Admin;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdMedia;
use Modules\Ads\Models\AdRevision;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Services\CategoryTree;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Locations\Models\Location;
use Modules\Locations\Services\LocationTree;
use Modules\Settings\Settings;
use Modules\Subscriptions\Enums\SubscriptionSource;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Models\Package;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Repositories\SubscriptionRepository;
use Modules\Subscriptions\Services\SubscriptionService;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * TC-E4-06-01 to 11: `POST /api/v1/me/ads/{ad}/move-to-subscription` moves a free ad into a package (PLAN D24, D29).
 */
class MoveToSubscriptionTest extends TestCase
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
        $this->user = User::factory()->create(['status' => UserStatus::Active]);
        $this->as($this->user);
    }

    private function as(User|Admin $subject): void
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withToken(JWTAuth::fromUser($subject));
    }

    /**
     * A subscription already running, so ads published into it have an end date.
     *
     * @param  array<string, mixed>  $package
     */
    private function running(array $package = []): Subscription
    {
        return app(SubscriptionService::class)->grant(
            $this->user,
            Package::factory()->create($package + ['ads_count' => 2, 'period_days' => 30]),
            SubscriptionSource::AdminGift,
            now()->subDay(),
            now()->addDays(30),
        );
    }

    private function purchase(): Subscription
    {
        return app(SubscriptionService::class)->grant($this->user, Package::factory()->create(['ads_count' => 2, 'period_days' => 30]), SubscriptionSource::Purchase);
    }

    private function freeAd(string $state = 'live'): Ad
    {
        return Ad::factory()->{$state}()->create(['user_id' => $this->user->id, 'category_id' => $this->category->id, 'area_id' => $this->area->id]);
    }

    private function move(Ad $ad, Subscription $subscription): TestResponse
    {
        return $this->postJson("/api/v1/me/ads/{$ad->id}/move-to-subscription", ['subscription_id' => $subscription->id]);
    }

    public function test_t_c_e4_06_01_live_ad_moves_without_review_and_is_published_now(): void
    {
        $subscription = $this->running();
        $ad = $this->freeAd();

        $this->move($ad, $subscription)->assertOk()->assertJsonPath('data.status', 'live');

        $ad->refresh();
        $this->assertSame('subscription', $ad->source);
        $this->assertSame($subscription->id, $ad->subscription_id);
        $this->assertSame(1, $ad->subscription_position);
        $this->assertEquals(now(), $ad->published_at);
        $this->assertEquals($subscription->ends_at, $ad->expires_at);
    }

    public function test_t_c_e4_06_02_paused_ad_moves_and_stays_paused(): void
    {
        $subscription = $this->running();
        $ad = $this->freeAd('paused');

        $this->move($ad, $subscription)->assertOk();

        $ad->refresh();
        $this->assertSame(AdStatus::Paused, $ad->status);
        $this->assertSame($subscription->id, $ad->subscription_id);
        $this->assertEquals($subscription->ends_at, $ad->expires_at);
        $this->assertTrue($ad->published_at->isBefore(now()));
    }

    public function test_t_c_e4_06_03_free_slot_is_free_at_once_after_the_move(): void
    {
        app(Settings::class)->set('free_ad_slots', 1);
        $ad = $this->freeAd();
        $this->getJson('/api/v1/me/allowance')->assertJsonPath('data.free', 0);

        $this->move($ad, $this->running())->assertOk();

        $this->getJson('/api/v1/me/allowance')->assertJsonPath('data.free', 1);
    }

    public function test_t_c_e4_06_04_move_into_an_approved_purchase_starts_it(): void
    {
        $subscription = $this->purchase();
        $ad = $this->freeAd('expired');

        $this->move($ad, $subscription)->assertOk()->assertJsonPath('data.status', 'live');

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertEquals(now(), $subscription->starts_at);
        $this->assertEquals($subscription->ends_at, $ad->refresh()->expires_at);
    }

    public function test_paused_ad_moved_into_a_purchase_that_has_not_started_expires_with_it_once_it_starts(): void
    {
        $subscription = $this->purchase();
        $paused = $this->freeAd('paused');

        $this->move($paused, $subscription)->assertOk();
        $this->assertNull($paused->refresh()->expires_at, 'no end exists before the purchase starts');

        $this->move($this->freeAd('live'), $subscription)->assertOk();

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertEquals($subscription->ends_at, $paused->refresh()->expires_at);
    }

    public function test_paused_ad_placed_in_a_purchase_gets_its_end_when_day_8_starts_the_purchase(): void
    {
        $subscription = $this->purchase();
        $paused = $this->freeAd('paused');
        $this->move($paused, $subscription)->assertOk();

        $this->travelTo(now()->addDays(8));
        $this->artisan('subscriptions:tick')->assertSuccessful();

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertEquals($subscription->ends_at, $paused->refresh()->expires_at);
    }

    public function test_t_c_e4_06_05_open_revision_stays_open_after_the_move(): void
    {
        $ad = $this->freeAd();
        $revision = AdRevision::factory()->create(['ad_id' => $ad->id, 'category_id' => $this->category->id]);

        $this->move($ad, $this->running())->assertOk();

        $this->assertSame('open', $revision->refresh()->status);
    }

    public function test_t_c_e4_06_06_pending_ad_moves_and_rejection_returns_the_place_to_the_subscription(): void
    {
        app(Settings::class)->set('free_ad_slots', 1);
        $subscription = $this->running();
        $ad = $this->freeAd('pending');

        $this->move($ad, $subscription)->assertOk()->assertJsonPath('data.status', 'pending');
        $ad->refresh();
        $this->assertSame(1, $ad->subscription_position);
        $this->assertNull($ad->published_at);

        $role = Role::create(['name' => 'دور مراجعة', 'guard_name' => 'admin']);
        $role->syncPermissions(['ads.review']);
        $this->as(Admin::factory()->create()->assignRole($role));
        $this->postJson("/api/v1/admin/ads/{$ad->id}/reject", ['reason' => 'الصور غير واضحة'])->assertOk();

        $ad->refresh();
        $this->assertNull($ad->subscription_position);
        $this->assertSame($subscription->id, $ad->subscription_id);
        $this->as($this->user);
        $this->getJson('/api/v1/me/allowance')->assertJsonPath('data.free', 1);
        $this->assertSame([], app(SubscriptionRepository::class)->takenPositions($subscription->id));
    }

    public function test_t_c_e4_06_07_move_into_a_locked_restricted_category_is_refused(): void
    {
        $restricted = Category::factory()->childOf(Category::factory()->create(['restricted' => true]))->create();
        $ad = $this->freeAd();
        $ad->update(['category_id' => $restricted->id]);

        $this->move($ad, $this->running())->assertUnprocessable()->assertJsonPath('code', 'catalog.category_not_postable');

        $this->move($ad, $this->running(['unlocked_category_ids' => [$restricted->parent_id]]))->assertOk();
    }

    public function test_t_c_e4_06_08_media_over_package_limits_answers_needs_edit(): void
    {
        $ad = $this->freeAd();

        foreach ([1, 2] as $position) {
            AdMedia::create(['ad_id' => $ad->id, 'kind' => 'image', 'path' => "ads/$position.jpg", 'position' => $position]);
        }

        $this->move($ad, $this->running(['max_images_per_ad' => 1]))->assertUnprocessable()->assertJsonPath('code', 'ads.needs_edit');
        $this->assertNull($ad->refresh()->subscription_id);

        $this->move($ad, $this->running(['max_images_per_ad' => 2]))->assertOk();
    }

    public function test_t_c_e4_06_09_full_subscription_answers_no_ads_left(): void
    {
        $subscription = $this->running(['ads_count' => 1]);
        Ad::factory()->live()->inSubscription($subscription, 1)->create(['category_id' => $this->category->id, 'area_id' => $this->area->id]);
        $ad = $this->freeAd();

        $this->move($ad, $subscription)->assertConflict()->assertJsonPath('code', 'subscriptions.no_ads_left');
        $this->assertNull($ad->refresh()->subscription_id);
    }

    public function test_t_c_e4_06_10_suspended_and_rejected_ads_cannot_move(): void
    {
        $subscription = $this->running();

        foreach (['suspended', 'rejected'] as $state) {
            $this->move($this->freeAd($state), $subscription)->assertConflict()->assertJsonPath('code', 'ads.invalid_state');
        }
    }

    public function test_t_c_e4_06_11_paid_ad_cannot_move_back_to_free(): void
    {
        $subscription = $this->running();
        $ad = $this->freeAd();
        $this->move($ad, $subscription)->assertOk();

        $this->move($ad, $this->running())->assertConflict()->assertJsonPath('code', 'ads.invalid_state');
        $this->postJson("/api/v1/me/ads/{$ad->id}/move-to-free")->assertNotFound();
        $this->assertSame('subscription', $ad->refresh()->source);
    }

    public function test_another_users_ad_is_a_404(): void
    {
        $ad = Ad::factory()->live()->create();

        $this->move($ad, $this->running())->assertNotFound();
    }
}
