<?php

namespace Tests\Feature\Ads;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Admin\Models\Admin;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Ads\Services\AdReviewService;
use Modules\Ads\Services\AllowanceService;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Services\CategoryTree;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Locations\Models\Location;
use Modules\Locations\Services\LocationTree;
use Modules\Notification\Services\NotificationTextRenderer;
use Modules\Settings\Settings;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Models\Subscription;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * TC-E4-09-12 to 15 and the D29 rejection text: a rejected paid ad goes back to its own subscription; only `as_free`
 * makes it a free ad, and only when that subscription has ended or is full.
 */
class FreeResubmitTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    private Location $area;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $main = Category::factory()->create();
        $this->category = Category::factory()->childOf($main)->create();
        CategoryField::factory()->for($main)->ofType('images')->system()->create(['settings' => ['max_files' => 3, 'max_size_mb' => 1]]);
        app(CategoryTree::class)->forget();
        $this->area = Location::factory()->areaOf(Location::factory()->create())->create();
        app(LocationTree::class)->forget();
        $this->user = User::factory()->create(['status' => UserStatus::Active, 'locale' => 'en']);
        app(Settings::class)->set('free_ad_slots', 2);
    }

    private function asUser(): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($this->user));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function subscription(array $attributes = []): Subscription
    {
        return Subscription::factory()->active()->create($attributes + ['user_id' => $this->user->id, 'ads_count' => 2]);
    }

    private function endedSubscription(): Subscription
    {
        return $this->subscription(['status' => SubscriptionStatus::Ended, 'starts_at' => now()->subDays(40), 'ends_at' => now()->subDays(10)]);
    }

    private function paidRejected(Subscription $subscription, ?Category $category = null): Ad
    {
        return Ad::factory()->rejected()->create([
            'user_id' => $this->user->id,
            'category_id' => ($category ?? $this->category)->id,
            'area_id' => $this->area->id,
            'source' => 'subscription',
            'subscription_id' => $subscription->id,
            'subscription_position' => null,
        ]);
    }

    private function restrictedLeaf(): Category
    {
        return Category::factory()->childOf(Category::factory()->create(['restricted' => true]))->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function resubmit(Ad $ad, array $overrides = []): TestResponse
    {
        return $this->asUser()->putJson("/api/v1/me/ads/{$ad->id}", $overrides + [
            'title' => 'عنوان معدل للإعلان',
            'description' => 'وصف جديد للإعلان.',
            'price' => 5000,
            'area_id' => $this->area->id,
            'phone' => '01001234567',
            'show_phone' => true,
            'show_whatsapp' => false,
            'values' => [],
            'gallery' => [],
        ]);
    }

    public function test_t_c_e4_09_12_rejected_paid_ad_resubmits_to_its_own_subscription(): void
    {
        $subscription = $this->subscription();
        $ad = $this->paidRejected($subscription);

        $this->resubmit($ad)->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.source', 'subscription')
            ->assertJsonPath('data.subscription_id', $subscription->id)
            ->assertJsonPath('data.subscription_position', 1);
        $this->assertSame(0, app(AllowanceService::class)->heldSlots($this->user));
    }

    public function test_t_c_e4_09_12_an_ended_subscription_refuses_the_resubmit_and_takes_no_free_slot(): void
    {
        $ad = $this->paidRejected($this->endedSubscription());

        $this->resubmit($ad)->assertStatus(409)->assertJsonPath('code', 'subscriptions.ended');
        $this->assertSame(AdStatus::Rejected, $ad->refresh()->status);
        $this->assertSame(0, app(AllowanceService::class)->heldSlots($this->user));
    }

    public function test_t_c_e4_09_12_a_full_subscription_refuses_the_resubmit_and_takes_no_free_slot(): void
    {
        $subscription = $this->subscription(['ads_count' => 1]);
        Ad::factory()->live()->inSubscription($subscription, 1)->create(['category_id' => $this->category->id, 'area_id' => $this->area->id]);
        $ad = $this->paidRejected($subscription);

        $this->resubmit($ad)->assertStatus(409)->assertJsonPath('code', 'subscriptions.no_ads_left');
        $this->assertSame(AdStatus::Rejected, $ad->refresh()->status);
        $this->assertSame(0, app(AllowanceService::class)->heldSlots($this->user));
    }

    public function test_t_c_e4_09_13_as_free_is_refused_while_the_subscription_has_room(): void
    {
        $ad = $this->paidRejected($this->subscription());

        $this->resubmit($ad, ['as_free' => true])->assertStatus(409)->assertJsonPath('code', 'ads.free_resubmit_not_allowed');
        $this->assertSame(AdStatus::Rejected, $ad->refresh()->status);
    }

    public function test_t_c_e4_09_13_as_free_is_refused_for_a_rejected_free_ad(): void
    {
        $ad = Ad::factory()->rejected()->create(['user_id' => $this->user->id, 'category_id' => $this->category->id, 'area_id' => $this->area->id]);

        $this->resubmit($ad, ['as_free' => true])->assertStatus(409)->assertJsonPath('code', 'ads.free_resubmit_not_allowed');
    }

    public function test_t_c_e4_09_14_as_free_follows_free_slot_duration_media_and_restricted_rules(): void
    {
        $subscription = $this->endedSubscription();
        $ad = $this->paidRejected($subscription);

        $this->resubmit($ad, ['as_free' => true])->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.source', 'free')
            ->assertJsonPath('data.subscription_id', null)
            ->assertJsonPath('data.subscription_position', null);
        $this->assertSame(1, app(AllowanceService::class)->heldSlots($this->user));

        $admin = Admin::factory()->create();
        $approved = app(AdReviewService::class)->approve($admin, $ad->id);
        $days = (int) app(Settings::class)->get('free_ad_duration_days');
        $this->assertTrue($approved->expires_at->between(now()->addDays($days - 1), now()->addDays($days + 1)));
    }

    public function test_t_c_e4_09_14_as_free_without_a_free_slot_is_refused(): void
    {
        app(Settings::class)->set('free_ad_slots', 0);
        $ad = $this->paidRejected($this->endedSubscription());

        $this->resubmit($ad, ['as_free' => true])->assertStatus(409)->assertJsonPath('code', 'ads.no_free_slot');
        $this->assertSame($ad->subscription_id, $ad->refresh()->subscription_id);
    }

    public function test_t_c_e4_09_14_as_free_applies_the_free_media_limits(): void
    {
        $ad = $this->paidRejected($this->endedSubscription());

        $this->resubmit($ad, ['as_free' => true, 'gallery' => [1, 2, 3, 4]])->assertStatus(422)->assertJsonValidationErrorFor('gallery');
        $this->assertSame('subscription', $ad->refresh()->source);
    }

    public function test_t_c_e4_09_14_as_free_is_refused_in_a_restricted_category(): void
    {
        $restricted = $this->restrictedLeaf();
        $subscription = $this->endedSubscription();
        $subscription->update(['unlocked_category_ids' => [$restricted->parent_id]]);
        $ad = $this->paidRejected($subscription, $restricted);

        $this->resubmit($ad, ['as_free' => true])->assertStatus(422)->assertJsonPath('code', 'catalog.category_not_postable');
        $this->assertSame('subscription', $ad->refresh()->source);
    }

    public function test_t_c_e4_09_15_owner_ad_response_shows_free_resubmit_with_blocked_by(): void
    {
        $room = $this->paidRejected($this->subscription());
        $ended = $this->paidRejected($this->endedSubscription());
        $restricted = $this->restrictedLeaf();
        $restrictedAd = $this->paidRejected($this->endedSubscription(), $restricted);
        $free = Ad::factory()->rejected()->create(['user_id' => $this->user->id, 'category_id' => $this->category->id, 'area_id' => $this->area->id]);

        $this->asUser()->getJson("/api/v1/me/ads/{$room->id}")->assertOk()
            ->assertJsonPath('data.free_resubmit', ['allowed' => false, 'blocked_by' => 'subscription_has_room', 'category_restricted' => false, 'free_slots_available' => 2]);
        $this->asUser()->getJson("/api/v1/me/ads/{$ended->id}")
            ->assertJsonPath('data.free_resubmit', ['allowed' => true, 'blocked_by' => null, 'category_restricted' => false, 'free_slots_available' => 2]);
        $this->asUser()->getJson("/api/v1/me/ads/{$restrictedAd->id}")
            ->assertJsonPath('data.free_resubmit.blocked_by', 'category_restricted')
            ->assertJsonPath('data.free_resubmit.category_restricted', true)
            ->assertJsonPath('data.free_resubmit.allowed', false);
        $this->asUser()->getJson("/api/v1/me/ads/{$free->id}")->assertJsonPath('data.free_resubmit', null);

        app(Settings::class)->set('free_ad_slots', 0);
        $this->asUser()->getJson("/api/v1/me/ads/{$ended->id}")
            ->assertJsonPath('data.free_resubmit', ['allowed' => false, 'blocked_by' => 'no_free_slot', 'category_restricted' => false, 'free_slots_available' => 0]);
    }

    public function test_rejecting_a_paid_ad_tells_the_owner_where_the_place_went_in_their_language(): void
    {
        $subscription = $this->subscription(['name' => ['ar' => 'باقة ذهبية', 'en' => 'Gold']]);
        $ad = Ad::factory()->pending()->inSubscription($subscription, 1)->create(['category_id' => $this->category->id, 'area_id' => $this->area->id, 'title' => 'Bike']);

        app(AdReviewService::class)->reject(Admin::factory()->create(), $ad->id, 'blurry photos');

        $data = $this->user->notifications()->sole()->data;
        $this->assertSame('paid_ad_rejected', $data['event']);
        $en = app(NotificationTextRenderer::class)->render($data, 'en');
        $this->assertStringContainsString('Bike', $en);
        $this->assertStringContainsString('blurry photos', $en);
        $this->assertStringContainsString('back in Gold (2 places left)', $en);
        $this->assertStringContainsString('not reserved', $en);
        $this->assertStringContainsString('free ad', $en);
        $this->assertStringContainsString('باقة ذهبية', app(NotificationTextRenderer::class)->render($data, 'ar'));
    }
}
