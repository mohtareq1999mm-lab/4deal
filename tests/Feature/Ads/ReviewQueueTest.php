<?php

namespace Tests\Feature\Ads;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Models\Admin;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Events\AdApproved;
use Modules\Ads\Events\AdRejected;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdRevision;
use Modules\Ads\Notifications\AdApprovedNotification;
use Modules\Ads\Notifications\AdRejectedNotification;
use Modules\Ads\Services\AllowanceService;
use Modules\Audit\Models\AuditEntry;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryTree;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Locations\Models\Location;
use Modules\Locations\Services\LocationTree;
use Modules\Settings\Settings;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * TC-E3-02-01 to 09 and TC-E2-01-30: the Admin review queue, approve and reject (new ads and revision rejection).
 */
class ReviewQueueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        $this->artisan('permissions:sync')->assertSuccessful();
        app(CategoryTree::class)->forget();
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

    private function reviewer(): static
    {
        return $this->actingAsAdminWith(['ads.review']);
    }

    private function leaf(): Category
    {
        return Category::factory()->childOf(Category::factory()->create())->create();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function pendingAd(array $attributes = []): Ad
    {
        return Ad::factory()->create($attributes + ['category_id' => $this->leaf()->id]);
    }

    public function test_t_c_e3_02_01_queue_lists_pending_ads_and_open_revisions_oldest_first(): void
    {
        $newest = $this->pendingAd(['submitted_at' => now()->subHours(1)]);
        $oldest = $this->pendingAd(['submitted_at' => now()->subDays(3)]);
        $live = Ad::factory()->live()->create(['category_id' => $this->leaf()->id, 'title' => 'العنوان المنشور']);
        AdRevision::factory()->create(['ad_id' => $live->id, 'category_id' => $live->category_id, 'payload' => ['title' => 'عنوان معدل'], 'submitted_at' => now()->subDays(1)]);
        Ad::factory()->live()->create();
        Ad::factory()->rejected()->create();

        $response = $this->reviewer()->getJson('/api/v1/admin/ads/review-queue')->assertOk();

        $this->assertSame([$oldest->id, $live->id, $newest->id], array_column($response->json('data'), 'ad_id'));
        $this->assertSame(['new', 'edit', 'new'], array_column($response->json('data'), 'type'));
        $edit = $response->json('data.1');
        $this->assertSame(['title'], $edit['changed']);
        $this->assertSame('العنوان المنشور', $edit['current']['title']);
        $this->assertSame('عنوان معدل', $edit['proposed']['title']);
        $this->assertSame(3, $response->json('meta.total'));
    }

    public function test_t_c_e3_02_02_queue_filters_by_type_category_area_and_date(): void
    {
        $parent = Category::factory()->create();
        $middle = Category::factory()->childOf($parent)->create();
        $leaf = Category::factory()->childOf($middle)->create();
        $other = $this->leaf();
        $governorate = Location::factory()->create();
        $area = Location::factory()->areaOf($governorate)->create();
        $otherArea = Location::factory()->areaOf(Location::factory()->create())->create();
        app(LocationTree::class)->forget();

        $inTree = $this->pendingAd(['category_id' => $leaf->id, 'area_id' => $area->id, 'submitted_at' => '2026-12-10 10:00:00']);
        $elsewhere = $this->pendingAd(['category_id' => $other->id, 'area_id' => $otherArea->id, 'submitted_at' => '2026-12-20 10:00:00']);
        $resubmit = $this->pendingAd(['category_id' => $other->id, 'area_id' => $area->id, 'rejection_reason' => 'x', 'submitted_at' => '2026-12-12 10:00:00']);

        $ids = fn (string $query): array => array_column($this->reviewer()->getJson("/api/v1/admin/ads/review-queue?$query")->assertOk()->json('data'), 'ad_id');

        $this->assertSame([$inTree->id], $ids("category_id={$middle->id}"));
        $this->assertSame([$inTree->id, $resubmit->id], $ids("governorate_id={$governorate->id}"));
        $this->assertSame([$elsewhere->id], $ids("area_id={$otherArea->id}"));
        $this->assertSame([$resubmit->id], $ids('type=resubmit'));
        $this->assertSame([$inTree->id, $elsewhere->id], $ids('type=new'));
        $this->assertSame([$resubmit->id], $ids('submitted_from=2026-12-11&submitted_to=2026-12-15'));
        $this->assertSame([], $ids('type=edit'));

        $this->reviewer()->getJson('/api/v1/admin/ads/review-queue?type=nonsense')->assertStatus(422)->assertJsonPath('code', 'validation.failed');
        $this->reviewer()->getJson('/api/v1/admin/ads/review-queue?submitted_from=2026-12-15&submitted_to=2026-12-01')->assertStatus(422);
    }

    public function test_t_c_e3_02_03_approving_a_new_ad_makes_it_live_with_dates(): void
    {
        app(Settings::class)->set('free_ad_duration_days', 10);
        $this->travelTo('2026-12-14 10:00:00');
        $ad = $this->pendingAd();

        $this->reviewer()->postJson("/api/v1/admin/ads/{$ad->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'live')
            ->assertJsonPath('data.id', $ad->id);

        $ad->refresh();
        $this->assertSame(AdStatus::Live, $ad->status);
        $this->assertSame('2026-12-14 10:00:00', $ad->published_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-24 23:59:59', $ad->expires_at->setTimezone('Africa/Cairo')->format('Y-m-d H:i:s'));

        $this->reviewer()->postJson("/api/v1/admin/ads/{$ad->id}/approve")->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
        $this->reviewer()->postJson('/api/v1/admin/ads/999999/approve')->assertNotFound();
    }

    public function test_t_c_e3_02_04_reject_needs_a_reason_the_owner_sees(): void
    {
        $ad = $this->pendingAd();

        $this->reviewer()->postJson("/api/v1/admin/ads/{$ad->id}/reject")->assertStatus(422)->assertJsonPath('code', 'validation.failed');
        $this->reviewer()->postJson("/api/v1/admin/ads/{$ad->id}/reject", ['reason' => str_repeat('م', 1001)])->assertStatus(422);
        $this->assertSame(AdStatus::Pending, $ad->fresh()->status);

        $this->reviewer()->postJson("/api/v1/admin/ads/{$ad->id}/reject", ['reason' => 'الصور غير واضحة'])->assertOk()->assertJsonPath('data.status', 'rejected');

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $owner = User::query()->findOrFail($ad->user_id);
        $owner->forceFill(['status' => UserStatus::Active])->save();
        $this->withToken(JWTAuth::fromUser($owner))
            ->getJson("/api/v1/me/ads/{$ad->id}")
            ->assertOk()
            ->assertJsonPath('data.rejection_reason', 'الصور غير واضحة');

        $this->reviewer()->postJson("/api/v1/admin/ads/{$ad->id}/reject", ['reason' => 'مرة أخرى'])->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
    }

    public function test_t_c_e3_02_05_approve_and_reject_are_audited(): void
    {
        $approved = $this->pendingAd();
        $rejected = $this->pendingAd();

        $this->reviewer()->postJson("/api/v1/admin/ads/{$approved->id}/approve")->assertOk();
        $this->reviewer()->postJson("/api/v1/admin/ads/{$rejected->id}/reject", ['reason' => 'مخالف'])->assertOk();

        $approve = AuditEntry::query()->where('event', 'ad.approved')->sole();
        $reject = AuditEntry::query()->where('event', 'ad.rejected')->sole();
        $this->assertSame($approved->id, (int) $approve->subject_id);
        $this->assertSame($rejected->id, (int) $reject->subject_id);
        $this->assertSame('مخالف', $reject->reason);
        $this->assertNotNull($approve->actor_id);
    }

    public function test_t_c_e3_02_06_owner_is_emailed_and_events_fire_after_commit(): void
    {
        Notification::fake();
        Event::fake([AdApproved::class, AdRejected::class]);
        $approved = $this->pendingAd();
        $rejected = $this->pendingAd();

        $this->reviewer()->postJson("/api/v1/admin/ads/{$approved->id}/approve")->assertOk();
        $this->reviewer()->postJson("/api/v1/admin/ads/{$rejected->id}/reject", ['reason' => 'مخالف'])->assertOk();

        Notification::assertSentTo(User::query()->find($approved->user_id), AdApprovedNotification::class);
        Notification::assertSentTo(User::query()->find($rejected->user_id), AdRejectedNotification::class, fn (AdRejectedNotification $notification): bool => $notification->reason === 'مخالف');
        Event::assertDispatched(AdApproved::class, fn (AdApproved $event): bool => $event->adId === $approved->id);
        Event::assertDispatched(AdRejected::class, fn (AdRejected $event): bool => $event->adId === $rejected->id && $event->reason === 'مخالف');

        $this->reviewer()->postJson("/api/v1/admin/ads/{$approved->id}/approve")->assertStatus(409);
        Notification::assertCount(2);
        Event::assertDispatchedTimes(AdApproved::class, 1);
    }

    public function test_t_c_e3_02_07_rejecting_a_never_approved_ad_frees_its_slot(): void
    {
        app(Settings::class)->set('free_ad_slots', 2);
        $user = User::factory()->create(['status' => UserStatus::Active]);
        $ad = $this->pendingAd(['user_id' => $user->id]);
        $this->pendingAd(['user_id' => $user->id]);
        $this->assertSame(0, app(AllowanceService::class)->summary($user)['free']);

        $this->reviewer()->postJson("/api/v1/admin/ads/{$ad->id}/reject", ['reason' => 'مخالف'])->assertOk();

        $this->assertSame(1, app(AllowanceService::class)->summary($user)['free']);
    }

    public function test_t_c_e3_02_08_rejecting_a_revision_keeps_the_slot_and_live_version(): void
    {
        $user = User::factory()->create(['status' => UserStatus::Active]);
        $ad = Ad::factory()->live()->create(['user_id' => $user->id, 'category_id' => $this->leaf()->id, 'title' => 'العنوان المنشور']);
        $revision = AdRevision::factory()->create(['ad_id' => $ad->id, 'category_id' => $ad->category_id, 'payload' => ['title' => 'عنوان معدل']]);
        $held = app(AllowanceService::class)->summary($user)['used'];

        $this->reviewer()->postJson("/api/v1/admin/ads/{$ad->id}/reject", ['reason' => 'عنوان مخالف'])->assertOk()->assertJsonPath('data.status', 'live');

        $revision->refresh();
        $this->assertSame('rejected', $revision->status);
        $this->assertSame('عنوان مخالف', $revision->reason);
        $this->assertNotNull($revision->decided_by_admin_id);
        $this->assertSame('العنوان المنشور', $ad->fresh()->title);
        $this->assertSame(AdStatus::Live, $ad->fresh()->status);
        $this->assertSame($held, app(AllowanceService::class)->summary($user)['used']);
        $this->assertSame(1, AuditEntry::query()->where('event', 'ad.rejected')->count());

        $this->reviewer()->postJson("/api/v1/admin/ads/{$ad->id}/reject", ['reason' => 'مرة أخرى'])->assertStatus(409);
    }

    public function test_t_c_e3_02_09_queue_routes_need_ads_review(): void
    {
        $ad = $this->pendingAd();
        $routes = [
            ['getJson', '/api/v1/admin/ads/review-queue', []],
            ['getJson', '/api/v1/admin/ads', []],
            ['getJson', "/api/v1/admin/ads/{$ad->id}", []],
            ['postJson', "/api/v1/admin/ads/{$ad->id}/approve", []],
            ['postJson', "/api/v1/admin/ads/{$ad->id}/reject", ['reason' => 'x']],
        ];

        foreach ($routes as [$method, $uri, $body]) {
            $this->app['auth']->forgetGuards();
            app('tymon.jwt')->unsetToken();
            $this->withHeader('Authorization', '');
            $this->{$method}($uri, $body)->assertStatus(401);
            $this->actingAsAdminWith(['categories.manage'])->{$method}($uri, $body)->assertStatus(403);
        }

        $this->assertSame(AdStatus::Pending, $ad->fresh()->status);
        $this->reviewer()->getJson('/api/v1/admin/ads')->assertOk()->assertJsonPath('data.0.id', $ad->id);
    }

    public function test_admin_list_filters_and_detail_shows_the_diff(): void
    {
        $live = Ad::factory()->live()->create(['category_id' => $this->leaf()->id, 'price' => 100]);
        $pending = $this->pendingAd();
        AdRevision::factory()->create(['ad_id' => $live->id, 'category_id' => $live->category_id, 'payload' => ['price' => 200]]);

        $this->reviewer()->getJson('/api/v1/admin/ads?status=pending')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $pending->id);
        $this->reviewer()->getJson("/api/v1/admin/ads?user_id={$live->user_id}")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $live->id);

        $detail = $this->reviewer()->getJson("/api/v1/admin/ads/{$live->id}")->assertOk();
        $detail->assertJsonPath('data.review.type', 'edit')->assertJsonPath('data.review.changed', ['price'])->assertJsonPath('data.owner.id', $live->user_id);
        $this->reviewer()->getJson('/api/v1/admin/ads/999999')->assertNotFound();
    }

    public function test_t_c_e2_01_30_pending_ad_in_hidden_category_is_approved(): void
    {
        $category = $this->leaf();
        $ad = $this->pendingAd(['category_id' => $category->id]);
        $category->forceFill(['hidden_at' => now()])->save();
        app(CategoryTree::class)->forget();

        $this->reviewer()->postJson("/api/v1/admin/ads/{$ad->id}/approve")->assertOk()->assertJsonPath('data.status', 'live');

        $this->assertSame(AdStatus::Live, $ad->fresh()->status);
    }
}
