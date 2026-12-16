<?php

namespace Tests\Feature\Subscriptions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Admin;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryTree;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Models\Subscription;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * TC-E4-08-07 and the end of E4-04 (D14, D15): what visitors, the review queue, approval and renewal do with the ads of
 * an ended subscription.
 */
class EndedSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
        app(CategoryTree::class)->forget();
    }

    /**
     * @return array<string, int>
     */
    private function leaf(): array
    {
        return ['category_id' => Category::factory()->childOf(Category::factory()->create())->create()->id];
    }

    private function asReviewer(): static
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions(['ads.review']);
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser(Admin::factory()->create()->assignRole($role)));
    }

    private function ended(): Subscription
    {
        return Subscription::factory()->create(['status' => SubscriptionStatus::Ended, 'starts_at' => now()->subDays(31), 'ends_at' => now()->subDay()]);
    }

    public function test_t_c_e4_08_07_paid_ad_past_its_end_is_not_public_before_the_tick(): void
    {
        $subscription = Subscription::factory()->active()->create(['ends_at' => now()->subMinute()]);
        $ad = Ad::factory()->live()->inSubscription($subscription, 1)->create(['expires_at' => $subscription->ends_at]);

        $this->assertSame(SubscriptionStatus::Active, $subscription->refresh()->status);
        $this->getJson("/api/v1/ads/{$ad->id}")->assertNotFound();
    }

    public function test_pending_ads_of_an_ended_subscription_are_not_in_the_queue_and_approve_answers_409(): void
    {
        $subscription = $this->ended();
        $waiting = Ad::factory()->pending()->inSubscription($subscription, 1)->create($this->leaf());
        $normal = Ad::factory()->pending()->create($this->leaf());

        $ids = array_column($this->asReviewer()->getJson('/api/v1/admin/ads/review-queue')->assertOk()->json('data'), 'ad_id');
        $this->assertSame([$normal->id], $ids);

        $this->asReviewer()->postJson("/api/v1/admin/ads/{$waiting->id}/approve")->assertStatus(409)->assertJsonPath('code', 'subscriptions.ended');
        $this->assertSame(AdStatus::Pending, $waiting->refresh()->status);
    }

    public function test_approve_refuses_a_paid_ad_whose_end_passed_before_the_tick(): void
    {
        $subscription = Subscription::factory()->active()->create(['ends_at' => now()->subMinute()]);
        $ad = Ad::factory()->pending()->inSubscription($subscription, 1)->create($this->leaf());

        $this->asReviewer()->postJson("/api/v1/admin/ads/{$ad->id}/approve")->assertStatus(409)->assertJsonPath('code', 'subscriptions.ended');
    }

    public function test_the_free_renew_endpoint_refuses_a_paid_ad(): void
    {
        $owner = User::factory()->create(['status' => UserStatus::Active]);
        $subscription = $this->ended();
        $ad = Ad::factory()->expired()->inSubscription($subscription, 1)->create(['user_id' => $owner->id, 'published_at' => now()->subMonths(2)]);
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        $this->withToken(JWTAuth::fromUser($owner))->postJson("/api/v1/me/ads/{$ad->id}/renew")->assertStatus(409)->assertJsonPath('code', 'ads.renewal_disabled');
    }
}
