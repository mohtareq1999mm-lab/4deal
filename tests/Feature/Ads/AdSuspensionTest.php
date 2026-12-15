<?php

namespace Tests\Feature\Ads;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Modules\Admin\Models\Admin;
use Modules\Ads\Events\AdReinstated;
use Modules\Ads\Events\AdSuspended;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdFieldValue;
use Modules\Ads\Models\AdRevision;
use Modules\Ads\Notifications\AdReinstatedNotification;
use Modules\Ads\Notifications\AdSuspendedNotification;
use Modules\Ads\Services\AllowanceService;
use Modules\Audit\Models\AuditEntry;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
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
 * TC-E3-08-01 to 11: the Admin suspends and reinstates an ad, and the owner sends corrections.
 */
class AdSuspensionTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    private CategoryField $field;

    private Location $area;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
        app(CategoryTree::class)->forget();
        $main = Category::factory()->create();
        $this->category = Category::factory()->childOf($main)->create();
        $this->field = CategoryField::factory()->for($main)->ofType('short_text')->create(['is_required' => true]);
        CategoryField::factory()->for($main)->ofType('images')->system()->create(['settings' => ['max_files' => 3, 'max_size_mb' => 1]]);
        app(CategoryTree::class)->forget();
        $this->area = Location::factory()->areaOf(Location::factory()->create())->create();
        app(LocationTree::class)->forget();
        $this->user = User::factory()->create(['status' => UserStatus::Active]);
    }

    private function as(User|Admin $who): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($who));
    }

    /**
     * @param  list<string>  $permissions
     */
    private function adminWith(array $permissions): Admin
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions($permissions);

        return Admin::factory()->create()->assignRole($role);
    }

    private function suspender(): static
    {
        return $this->as($this->adminWith(['ads.suspend']));
    }

    private function reviewer(): static
    {
        return $this->as($this->adminWith(['ads.review']));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function ad(string $state = 'live', array $attributes = []): Ad
    {
        $ad = Ad::factory()->{$state}()->create($attributes + [
            'user_id' => $this->user->id,
            'category_id' => $this->category->id,
            'area_id' => $this->area->id,
        ]);
        AdFieldValue::query()->create(['ad_id' => $ad->id, 'category_field_id' => $this->field->id, 'value_text' => 'قديم']);

        return $ad;
    }

    private function suspend(Ad $ad, string $mode = 'correction'): TestResponse
    {
        return $this->suspender()->postJson("/api/v1/admin/ads/{$ad->id}/suspend", ['reason' => 'محتوى مخالف', 'mode' => $mode]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return [
            'title' => 'عنوان بعد التصحيح',
            'description' => 'وصف مصحح للإعلان.',
            'price' => 5000,
            'area_id' => $this->area->id,
            'phone' => '01001234567',
            'whatsapp' => null,
            'show_phone' => true,
            'show_whatsapp' => false,
            'values' => [$this->field->id => 'جديد'],
            'gallery' => [],
        ];
    }

    private function correct(Ad $ad): TestResponse
    {
        return $this->as($this->user)->putJson("/api/v1/me/ads/{$ad->id}", $this->payload());
    }

    public function test_t_c_e3_08_01_admin_suspends_with_reason_and_mode(): void
    {
        $live = $this->ad();
        $paused = $this->ad('paused');

        $this->suspend($live)->assertOk()
            ->assertJsonPath('data.status', 'suspended')
            ->assertJsonPath('data.suspension.mode', 'correction')
            ->assertJsonPath('data.suspension.reason', 'محتوى مخالف')
            ->assertJsonPath('data.suspension.corrections_left', 3);
        $this->suspend($paused, 'final')->assertOk()->assertJsonPath('data.suspension.mode', 'final')->assertJsonPath('data.suspension.corrections_left', 0);

        $this->assertSame('live', $live->fresh()->status_before_suspension->value);
        $this->assertSame('paused', $paused->fresh()->status_before_suspension->value);
        $this->suspender()->postJson("/api/v1/admin/ads/{$live->id}/suspend", ['mode' => 'final'])->assertStatus(422)->assertJsonPath('code', 'validation.failed');
        $this->suspender()->postJson("/api/v1/admin/ads/{$live->id}/suspend", ['reason' => 'x', 'mode' => 'other'])->assertStatus(422);
        $this->suspend($live)->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
        $this->suspend($this->ad('pending'))->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
        $this->suspend($this->ad('expired'))->assertStatus(409);
        $this->suspender()->postJson('/api/v1/admin/ads/999999/suspend', ['reason' => 'x', 'mode' => 'final'])->assertStatus(404);
    }

    public function test_t_c_e3_08_02_owner_is_emailed_and_suspension_is_audited(): void
    {
        Notification::fake();
        Event::fake([AdSuspended::class]);
        $ad = $this->ad();

        $this->suspend($ad, 'final')->assertOk();

        Notification::assertSentTo($this->user, AdSuspendedNotification::class, fn (AdSuspendedNotification $notification): bool => $notification->reason === 'محتوى مخالف' && $notification->mode === 'final');
        Event::assertDispatched(AdSuspended::class, fn (AdSuspended $event): bool => $event->adId === $ad->id && $event->mode === 'final');
        $entry = AuditEntry::query()->where('event', 'ad.suspended')->sole();
        $this->assertSame($ad->id, $entry->subject_id);
        $this->assertSame('محتوى مخالف', $entry->reason);
    }

    public function test_t_c_e3_08_03_suspension_cancels_the_open_revision(): void
    {
        $ad = $this->ad();
        $revision = AdRevision::factory()->create(['ad_id' => $ad->id, 'category_id' => $ad->category_id]);

        $this->suspend($ad)->assertOk();

        $this->assertSame('cancelled', $revision->fresh()->status);
        $this->assertNotNull($revision->fresh()->decided_at);
        $this->assertNull($ad->fresh()->openRevision);
    }

    public function test_t_c_e3_08_04_owner_cannot_reinstate_or_act_on_a_final_suspension(): void
    {
        $ad = $this->ad('suspended', ['suspension_mode' => 'final']);

        $this->as($this->user)->postJson("/api/v1/admin/ads/{$ad->id}/reinstate")->assertStatus(401);
        $this->reviewer()->postJson("/api/v1/admin/ads/{$ad->id}/reinstate")->assertStatus(403);
        $this->reviewer()->postJson("/api/v1/admin/ads/{$ad->id}/suspend", ['reason' => 'x', 'mode' => 'final'])->assertStatus(403);
        $this->correct($ad)->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
        $this->as($this->user)->postJson("/api/v1/me/ads/{$ad->id}/replace", ['category_id' => $this->category->id] + $this->payload())->assertStatus(409);
        $this->assertSame('suspended', $ad->fresh()->status->value);
        $this->assertSame(0, AdRevision::query()->count());
    }

    public function test_t_c_e3_08_05_reinstate_returns_to_previous_state(): void
    {
        Notification::fake();
        Event::fake([AdReinstated::class]);
        $live = $this->ad('suspended', ['status_before_suspension' => 'live']);
        $paused = $this->ad('suspended', ['status_before_suspension' => 'paused']);

        $this->suspender()->postJson("/api/v1/admin/ads/{$live->id}/reinstate")->assertOk()->assertJsonPath('data.status', 'live')->assertJsonPath('data.suspension', null);
        $this->suspender()->postJson("/api/v1/admin/ads/{$paused->id}/reinstate")->assertOk()->assertJsonPath('data.status', 'paused');

        $fresh = $live->fresh();
        $this->assertNull($fresh->suspension_mode);
        $this->assertNull($fresh->status_before_suspension);
        Notification::assertSentToTimes($live->user, AdReinstatedNotification::class, 1);
        Notification::assertCount(2);
        Event::assertDispatched(AdReinstated::class, fn (AdReinstated $event): bool => $event->adId === $live->id);
        $this->assertSame(2, AuditEntry::query()->where('event', 'ad.reinstated')->count());
        $this->suspender()->postJson("/api/v1/admin/ads/{$live->id}/reinstate")->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
        $this->suspender()->postJson("/api/v1/admin/ads/{$this->ad('pending')->id}/reinstate")->assertStatus(409);
    }

    public function test_t_c_e3_08_06_reinstate_after_expiry_date_gives_expired(): void
    {
        $ad = $this->ad('suspended', ['expires_at' => now()->subHour()]);

        $this->suspender()->postJson("/api/v1/admin/ads/{$ad->id}/reinstate")->assertOk()->assertJsonPath('data.status', 'expired');
    }

    public function test_t_c_e3_08_07_suspension_never_returns_the_slot(): void
    {
        $this->ad();
        $ad = $this->ad();
        $allowance = app(AllowanceService::class);
        $this->assertSame(2, $allowance->heldSlots($this->user));

        $this->suspend($ad)->assertOk();
        $this->assertSame(2, $allowance->heldSlots($this->user));

        $this->suspender()->postJson("/api/v1/admin/ads/{$ad->id}/reinstate")->assertOk();
        $this->assertSame(2, $allowance->heldSlots($this->user));
        $this->assertSame(0, $allowance->summary($this->user)['free']);

        $this->suspend($ad, 'final')->assertOk();
        $this->assertSame(2, $allowance->heldSlots($this->user));
    }

    public function test_t_c_e3_08_08_correction_is_reviewed_without_a_new_slot(): void
    {
        $ad = $this->ad();
        $this->suspend($ad)->assertOk();
        $held = app(AllowanceService::class)->heldSlots($this->user);

        $this->correct($ad)->assertOk()
            ->assertJsonPath('data.status', 'suspended')
            ->assertJsonPath('data.open_revision.type', 'correction');
        $this->assertSame($held, app(AllowanceService::class)->heldSlots($this->user));
        $this->reviewer()->getJson('/api/v1/admin/ads/review-queue?type=correction')->assertOk()->assertJsonPath('meta.total', 1);

        $this->reviewer()->postJson("/api/v1/admin/ads/{$ad->id}/approve")->assertOk()
            ->assertJsonPath('data.status', 'live')
            ->assertJsonPath('data.title', 'عنوان بعد التصحيح')
            ->assertJsonPath('data.suspension', null);

        $fresh = $ad->fresh();
        $this->assertNull($fresh->suspension_mode);
        $this->assertSame(0, $fresh->correction_count);
        $this->assertSame('approved', AdRevision::query()->sole()->status);
    }

    public function test_t_c_e3_08_09_third_rejected_correction_makes_it_final(): void
    {
        $ad = $this->ad('suspended', ['status_before_suspension' => 'live']);

        foreach ([1, 2] as $count) {
            $this->correct($ad)->assertOk();
            $this->reviewer()->postJson("/api/v1/admin/ads/{$ad->id}/reject", ['reason' => 'ما زال مخالفا'])->assertOk()
                ->assertJsonPath('data.suspension.mode', 'correction')
                ->assertJsonPath('data.suspension.corrections_left', 3 - $count);
        }

        $this->correct($ad)->assertOk();
        $this->reviewer()->postJson("/api/v1/admin/ads/{$ad->id}/reject", ['reason' => 'ما زال مخالفا'])->assertOk()
            ->assertJsonPath('data.suspension.mode', 'final')
            ->assertJsonPath('data.suspension.corrections_left', 0);
        $this->assertSame(3, $ad->fresh()->correction_count);
        $this->correct($ad)->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
    }

    public function test_t_c_e3_08_10_final_slot_frees_one_month_after_publication_only_with_renewal_on(): void
    {
        $allowance = app(AllowanceService::class);
        $this->ad('suspended', ['suspension_mode' => 'final', 'published_at' => now()->subMonths(2)]);
        $this->ad('suspended', ['suspension_mode' => 'final', 'published_at' => now()->subDay()]);
        $this->ad('suspended', ['suspension_mode' => 'correction', 'published_at' => now()->subMonths(2)]);

        $this->assertSame(2, $allowance->heldSlots($this->user));

        app(Settings::class)->set('free_allowance_renews_monthly', false);
        $this->assertSame(3, $allowance->heldSlots($this->user));
    }

    public function test_t_c_e3_08_11_suspend_routes_need_ads_suspend(): void
    {
        $ad = $this->ad();

        $this->postJson("/api/v1/admin/ads/{$ad->id}/suspend", ['reason' => 'x', 'mode' => 'final'])->assertStatus(401);

        $this->as($this->adminWith(['ads.review', 'ads.move']))->postJson("/api/v1/admin/ads/{$ad->id}/suspend", ['reason' => 'x', 'mode' => 'final'])->assertStatus(403);
        $this->as($this->adminWith(['ads.review', 'ads.move']))->postJson("/api/v1/admin/ads/{$ad->id}/reinstate")->assertStatus(403);
        $this->assertSame('live', $ad->fresh()->status->value);
    }
}
