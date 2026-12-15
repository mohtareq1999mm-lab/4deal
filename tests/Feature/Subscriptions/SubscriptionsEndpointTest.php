<?php

namespace Tests\Feature\Subscriptions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Modules\Admin\Models\Admin;
use Modules\Audit\Models\AuditEntry;
use Modules\Catalog\Models\Category;
use Modules\Identity\Models\User;
use Modules\Notification\Services\NotificationTextRenderer;
use Modules\Subscriptions\Enums\SubscriptionSource;
use Modules\Subscriptions\Models\Package;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Notifications\GiftReceivedNotification;
use Modules\Subscriptions\Services\SubscriptionService;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SubscriptionsEndpointTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(12, 0));
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsAdminWith(array $permissions): static
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions($permissions);
        $admin = Admin::factory()->create()->assignRole($role);

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($admin));
    }

    private function actingAsUser(User $user): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($user));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function giftBody(Package $package, array $overrides = []): array
    {
        return $overrides + ['package_id' => $package->id, 'start_date' => '2026-12-25', 'end_date' => '2027-01-18'];
    }

    public function test_t_c_e4_01_04_editing_a_package_does_not_change_a_running_subscription(): void
    {
        $package = Package::factory()->create(['price' => 500, 'ads_count' => 20, 'home_page_slots' => 3]);
        $subscription = app(SubscriptionService::class)->grant(User::factory()->create(), $package, SubscriptionSource::Purchase);

        $this->actingAsAdminWith(['packages.manage'])->putJson("/api/v1/admin/packages/{$package->id}", [
            'name' => ['ar' => 'باقة جديدة'], 'price' => 900, 'ads_count' => 5, 'period_days' => 10,
        ])->assertOk();

        $fresh = $subscription->fresh();
        $this->assertSame([500, 20, 30, 3], [$fresh->price, $fresh->ads_count, $fresh->period_days, $fresh->home_page_slots]);
        $this->assertSame($subscription->name, $fresh->name);
    }

    public function test_t_c_e4_02_10_rights_and_limits_are_copied_at_grant(): void
    {
        $categoryId = Category::factory()->create()->id;
        $body = [
            'name' => ['ar' => 'باقة ذهبية'], 'price' => 500, 'ads_count' => 20, 'period_days' => 30, 'home_page_slots' => 3,
            'top_of_category' => true, 'related_ads' => true, 'unlocked_category_ids' => [$categoryId],
            'max_images_per_ad' => 8, 'max_videos_per_ad' => 1,
            'ad_limits' => [['ad_number' => 1, 'max_images_per_ad' => 10, 'max_videos_per_ad' => 2]],
        ];
        $packageId = $this->actingAsAdminWith(['packages.manage'])->postJson('/api/v1/admin/packages', $body)->assertCreated()->json('data.id');
        $user = User::factory()->create();

        $subscription = app(SubscriptionService::class)->grant($user, Package::findOrFail($packageId), SubscriptionSource::Purchase);

        $this->assertSame([3, true, true, 8, 1], [$subscription->home_page_slots, $subscription->top_of_category, $subscription->related_ads, $subscription->max_images_per_ad, $subscription->max_videos_per_ad]);
        $this->assertEquals([$categoryId], $subscription->unlocked_category_ids);
        $this->assertEquals($body['ad_limits'], $subscription->ad_limits);
    }

    public function test_t_c_e4_05_05_dashboard_shows_one_card_per_subscription(): void
    {
        $user = User::factory()->create();
        $other = Subscription::factory()->create();
        $first = Subscription::factory()->create(['user_id' => $user->id, 'ads_count' => 10, 'home_page_slots' => 2]);
        $second = Subscription::factory()->active()->create(['user_id' => $user->id, 'ads_count' => 5]);

        $cards = $this->actingAsUser($user)->getJson('/api/v1/me/subscriptions')->assertOk()->json('data.subscriptions');

        $this->assertSame([$second->id, $first->id], array_column($cards, 'id'));
        $this->assertNotContains($other->id, array_column($cards, 'id'));
        $this->assertSame(['approved', 10, 0, 10, 2, 0, 2], [$cards[1]['state'], $cards[1]['ads_count'], $cards[1]['ads_used'], $cards[1]['ads_left'], $cards[1]['home_page_slots'], $cards[1]['home_page_used'], $cards[1]['home_page_left']]);
        $this->assertSame('active', $cards[0]['state']);
        $this->assertNull($cards[0]['card_text']);
        $this->assertNotNull($cards[0]['ends_at']);
    }

    public function test_t_c_e4_05_06_free_allowance_card_shows_on_the_owner_dashboard(): void
    {
        $this->actingAsUser(User::factory()->create())->getJson('/api/v1/me/subscriptions')
            ->assertOk()
            ->assertJsonStructure(['data' => ['free_allowance' => ['slots', 'used', 'free', 'renews_monthly', 'duration_days'], 'subscriptions']])
            ->assertJsonPath('data.subscriptions', []);
    }

    public function test_t_c_e4_05_07_gift_before_start_shows_starts_and_ends_dates(): void
    {
        $user = User::factory()->create();
        $package = Package::factory()->create(['name' => ['ar' => 'باقة ذهبية', 'en' => 'Gold'], 'ads_count' => 20]);
        app(SubscriptionService::class)->grant($user, $package, SubscriptionSource::AdminGift, now()->addDays(5), now()->addDays(35));

        $card = $this->actingAsUser($user)->withHeader('Accept-Language', 'en')->getJson('/api/v1/me/subscriptions')->assertOk()->json('data.subscriptions.0');

        $this->assertSame('Gift from 4Deal: Gold. Starts 2026-12-25, ends 2027-01-24.', $card['card_text']);
        $this->assertSame(20, $card['ads_left']);
        $this->assertSame('approved', $card['state']);
    }

    public function test_t_c_e4_07_01_gift_runs_exactly_from_admin_start_to_admin_end(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $package = Package::factory()->create();

        $this->actingAsAdminWith(['subscriptions.gift'])->postJson("/api/v1/admin/users/{$user->id}/subscription-gifts", $this->giftBody($package))
            ->assertCreated()
            ->assertJsonPath('data.source', 'admin_gift')
            ->assertJsonPath('data.state', 'approved')
            ->assertJsonPath('data.starts_at', '2026-12-24T22:00:00+00:00')
            ->assertJsonPath('data.ends_at', '2027-01-18T21:59:59+00:00');

        $this->assertDatabaseCount('subscriptions', 1);
    }

    public function test_t_c_e4_07_03_gift_preview_shows_user_package_and_dates_before_confirm(): void
    {
        $user = User::factory()->create();
        $package = Package::factory()->create(['name' => ['ar' => 'باقة ذهبية', 'en' => 'Gold']]);

        $this->actingAsAdminWith(['subscriptions.gift'])->postJson("/api/v1/admin/users/{$user->id}/subscription-gifts/preview", $this->giftBody($package))
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.email', $user->email)
            ->assertJsonPath('data.package.id', $package->id)
            ->assertJsonPath('data.package.name.en', 'Gold')
            ->assertJsonPath('data.start_date', '2026-12-25')
            ->assertJsonPath('data.end_date', '2027-01-18');

        $this->assertDatabaseCount('subscriptions', 0);
        $this->assertSame(0, AuditEntry::where('event', 'subscription.gifted')->count());
    }

    public function test_gift_dates_are_validated(): void
    {
        $user = User::factory()->create();
        $package = Package::factory()->create();
        $admin = $this->actingAsAdminWith(['subscriptions.gift']);

        $admin->postJson("/api/v1/admin/users/{$user->id}/subscription-gifts", $this->giftBody($package, ['start_date' => '2026-12-19']))->assertStatus(422)->assertJsonPath('code', 'validation.failed');
        $admin->postJson("/api/v1/admin/users/{$user->id}/subscription-gifts", $this->giftBody($package, ['end_date' => '2026-12-24']))->assertStatus(422);
        $admin->postJson("/api/v1/admin/users/{$user->id}/subscription-gifts", $this->giftBody($package, ['package_id' => 9999]))->assertStatus(422);
        $admin->postJson('/api/v1/admin/users/99999/subscription-gifts', $this->giftBody($package))->assertNotFound();
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_t_c_e4_07_04_gift_received_notification_in_app_and_email(): void
    {
        Notification::fake();
        $user = User::factory()->create(['locale' => 'en']);
        $package = Package::factory()->create(['name' => ['ar' => 'باقة ذهبية', 'en' => 'Gold']]);

        $this->actingAsAdminWith(['subscriptions.gift'])->postJson("/api/v1/admin/users/{$user->id}/subscription-gifts", $this->giftBody($package))->assertCreated();

        Notification::assertSentTo($user, GiftReceivedNotification::class, function (GiftReceivedNotification $notification) use ($user): bool {
            $this->assertSame(['database', 'mail'], $notification->via($user));
            $this->assertStringContainsString('Gold', $notification->toMail($user)->render());
            $data = $notification->toArray($user);
            $this->assertSame('subscription_gift_received', $data['event']);
            $this->assertSame('Gift from 4Deal: Gold. Starts 2026-12-25, ends 2027-01-18.', app(NotificationTextRenderer::class)->render($data, 'en'));
            $this->assertStringContainsString('باقة ذهبية', (string) app(NotificationTextRenderer::class)->render($data, 'ar'));

            return true;
        });
    }

    public function test_t_c_e4_07_05_admin_without_subscriptions_gift_gets_403(): void
    {
        $user = User::factory()->create();
        $package = Package::factory()->create();
        $admin = $this->actingAsAdminWith(['subscriptions.view']);

        $admin->postJson("/api/v1/admin/users/{$user->id}/subscription-gifts", $this->giftBody($package))->assertForbidden();
        $admin->postJson("/api/v1/admin/users/{$user->id}/subscription-gifts/preview", $this->giftBody($package))->assertForbidden();
        $this->actingAsAdminWith(['subscriptions.gift'])->getJson("/api/v1/admin/users/{$user->id}/subscriptions")->assertForbidden();
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_t_c_e4_07_06_gift_is_audited_and_creates_no_payment_request(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $package = Package::factory()->create();

        $this->actingAsAdminWith(['subscriptions.gift'])->postJson("/api/v1/admin/users/{$user->id}/subscription-gifts", $this->giftBody($package))->assertCreated();

        $entry = AuditEntry::where('event', 'subscription.gifted')->sole();
        $this->assertSame(Subscription::sole()->id, $entry->subject_id);
        $this->assertNotNull($entry->actor_id);
        $this->assertSame(SubscriptionSource::AdminGift, Subscription::sole()->source);
        $this->assertFalse(Schema::hasTable('payment_requests'));
    }

    public function test_admin_lists_a_users_subscriptions(): void
    {
        $user = User::factory()->create();
        $mine = Subscription::factory()->create(['user_id' => $user->id]);
        Subscription::factory()->create();

        $this->actingAsAdminWith(['subscriptions.view'])->getJson("/api/v1/admin/users/{$user->id}/subscriptions")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id);
    }
}
