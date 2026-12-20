<?php

namespace Tests\Feature\Ads;

use App\Support\Time\BusinessTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Admin\Models\Admin;
use Modules\Ads\Models\Ad;
use Modules\Audit\Models\AuditEntry;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryTree;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Settings\Services\HomePageService;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Models\Subscription;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Epic 8, E8-04 and E8-05: the home slider placements (nomination, eligible list, hours, order, end rules, audit) and the
 * Admin override.
 */
class HomePlacementTest extends TestCase
{
    use RefreshDatabase;

    private const PLACEMENTS = '/api/v1/admin/placements/home';

    private User $owner;

    private Admin $admin;

    private int $place = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
        app(CategoryTree::class)->forget();
        $this->owner = User::factory()->create(['status' => UserStatus::Active]);
        $this->asAdmin();
        $this->postJson('/api/v1/admin/home/sections', ['type' => 'ads_slider', 'content' => ['ar' => 'إعلانات مميزة']])->assertCreated();
    }

    private function asAdmin(string ...$permissions): static
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions($permissions ?: ['placements.manage', 'home.edit']);
        $this->admin = Admin::factory()->create()->assignRole($role);
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($this->admin));
    }

    private function asOwner(): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($this->owner));
    }

    private function subscription(array $attributes = []): Subscription
    {
        return Subscription::factory()->active()->create($attributes + ['user_id' => $this->owner->id, 'ads_count' => 5, 'home_page_slots' => 2]);
    }

    /**
     * A live paid ad the owner nominated.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function nominated(?Subscription $subscription = null, array $attributes = []): Ad
    {
        return Ad::factory()->live()->inSubscription($subscription ?? $this->subscription(), ++$this->place)->create($attributes + ['show_on_home_page' => true]);
    }

    private function freeAd(): Ad
    {
        return Ad::factory()->live()->create(['user_id' => $this->owner->id]);
    }

    /**
     * A Cairo hour as the Admin sends it, `$hours` from the start of the current hour.
     */
    private function hour(int $hours): string
    {
        return app(BusinessTime::class)->toCairoHour(now()->startOfHour()->addHours($hours));
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function place(Ad $ad, array $extra = []): TestResponse
    {
        return $this->asAdmin()->postJson(self::PLACEMENTS, $extra + ['ad_id' => $ad->id, 'starts_at' => $this->hour(0), 'ends_at' => $this->hour(5)]);
    }

    private function override(Ad $ad, array $extra = []): TestResponse
    {
        return $this->place($ad, $extra + ['is_override' => true]);
    }

    /**
     * Ad ids in the slider of the public home page, in order; the cache is cleared first.
     *
     * @return list<int>
     */
    private function slider(): array
    {
        app(HomePageService::class)->forget();
        $section = collect($this->getJson('/api/v1/home')->assertOk()->json('data.sections'))->firstWhere('type', 'ads_slider');

        return collect($section['ads'])->pluck('id')->all();
    }

    private function audited(string $event): int
    {
        return AuditEntry::query()->where('event', $event)->count();
    }

    public function test_t_c_e8_04_01_nomination_over_the_package_number_is_refused(): void
    {
        $subscription = $this->subscription(['home_page_slots' => 1]);
        [$first, $second] = [$this->nominated($subscription, ['show_on_home_page' => false]), $this->nominated($subscription, ['show_on_home_page' => false])];

        $this->asOwner()->putJson("/api/v1/me/ads/{$first->id}/home-page", ['show_on_home_page' => true])->assertOk();
        $this->putJson("/api/v1/me/ads/{$second->id}/home-page", ['show_on_home_page' => true])->assertStatus(409)->assertJsonPath('code', 'subscriptions.no_home_page_left');
    }

    public function test_t_c_e8_04_02_eligible_list_has_only_nominated_live_paid_ads(): void
    {
        $eligible = $this->nominated();
        $this->nominated(null, ['show_on_home_page' => false]);
        $this->nominated(null, ['category_id' => Category::factory()->create(['hidden_at' => now()])->id]);
        $this->nominated($this->subscription(['home_page_slots' => 0]));
        $this->nominated($this->subscription(['status' => SubscriptionStatus::Ended, 'ends_at' => now()->subDay()]));
        Ad::factory()->paused()->inSubscription($this->subscription(), 1)->create(['show_on_home_page' => true]);
        $this->place($this->nominated())->assertCreated();
        $free = $this->freeAd();

        $ids = $this->asAdmin()->getJson(self::PLACEMENTS.'/eligible')->assertOk()->json('data.ads.*.id');

        $this->assertSame([$eligible->id], $ids);
        $this->assertNotContains($free->id, $ids);
        $this->asAdmin('ads.review')->getJson(self::PLACEMENTS.'/eligible')->assertForbidden();
    }

    public function test_t_c_e8_04_03_placement_with_start_and_end_to_the_hour(): void
    {
        $ad = $this->nominated();

        $this->place($ad)->assertCreated()
            ->assertJsonPath('data.ad_id', $ad->id)->assertJsonPath('data.starts_at', $this->hour(0))->assertJsonPath('data.ends_at', $this->hour(5))->assertJsonPath('data.is_override', false);
        $this->assertDatabaseHas('home_placements', ['ad_id' => $ad->id, 'ends_at' => now()->startOfHour()->addHours(5)->utc()->format('Y-m-d H:i:s')]);

        $other = $this->nominated();
        $this->place($other, ['starts_at' => substr($this->hour(0), 0, 14).'30'])->assertStatus(422)->assertJsonPath('code', 'validation.failed');
        $this->place($other, ['ends_at' => $this->hour(0)])->assertStatus(422);
        $this->place($other, ['starts_at' => $this->hour(-5), 'ends_at' => $this->hour(-2)])->assertStatus(422);
        $this->place($other, ['ad_id' => 999999])->assertNotFound();
    }

    public function test_t_c_e8_04_04_second_active_placement_for_an_ad_is_refused(): void
    {
        $ad = $this->nominated();
        $this->place($ad)->assertCreated();

        $this->place($ad)->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
        $this->assertDatabaseCount('home_placements', 1);
        $this->place($this->nominated(null, ['show_on_home_page' => false]))->assertStatus(409);
    }

    public function test_t_c_e8_04_05_placement_disappears_when_the_subscription_ends(): void
    {
        $subscription = $this->subscription();
        $ad = $this->nominated($subscription);
        $this->place($ad)->assertCreated();
        $this->assertSame([$ad->id], $this->slider());

        $subscription->update(['status' => SubscriptionStatus::Ended, 'ends_at' => now()->subMinute()]);

        $this->assertSame([], $this->slider());
    }

    public function test_t_c_e8_04_06_paused_ad_is_not_shown_and_its_time_keeps_running(): void
    {
        $ad = $this->nominated();
        $this->place($ad)->assertCreated();

        $ad->update(['status' => 'paused']);
        $this->assertSame([], $this->slider());
        $this->assertDatabaseHas('home_placements', ['ad_id' => $ad->id, 'ended_at' => null]);
        $this->asAdmin()->getJson(self::PLACEMENTS)->assertJsonPath('data.placements.0.ends_at', $this->hour(5));

        $ad->update(['status' => 'live']);
        $this->assertSame([$ad->id], $this->slider());
    }

    public function test_t_c_e8_04_07_slider_is_newest_first_until_reordered(): void
    {
        [$first, $second, $third] = [$this->nominated(), $this->nominated(), $this->nominated()];
        foreach ([$first, $second, $third] as $ad) {
            $this->place($ad)->assertCreated();
        }
        $this->assertSame([$third->id, $second->id, $first->id], $this->slider());

        $ids = $this->asAdmin()->getJson(self::PLACEMENTS)->json('data.placements.*.id');
        $this->assertCount(3, $ids);
        $this->asAdmin()->putJson(self::PLACEMENTS.'/order', ['ids' => array_slice($ids, 0, 2)])->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');

        $reordered = [$ids[2], $ids[0], $ids[1]];
        $this->putJson(self::PLACEMENTS.'/order', ['ids' => $reordered])->assertOk()->assertJsonPath('data.placements.*.id', $reordered);
        $this->assertSame([$first->id, $third->id, $second->id], $this->slider());

        $newest = $this->nominated();
        $this->place($newest)->assertCreated();
        $this->assertSame($newest->id, $this->slider()[0], 'a new placement goes first');
    }

    public function test_t_c_e8_04_08_owner_sees_nomination_status(): void
    {
        $ad = $this->nominated(null, ['show_on_home_page' => false]);
        $status = fn (): string => $this->asOwner()->getJson("/api/v1/me/ads/{$ad->id}")->assertOk()->json('data.home_page_status');

        $this->assertSame('not_nominated', $status());
        $this->putJson("/api/v1/me/ads/{$ad->id}/home-page", ['show_on_home_page' => true])->assertOk()->assertJsonPath('data.home_page_status', 'nominated');
        $this->assertSame('nominated', $status());

        $this->place($ad)->assertCreated();
        $this->assertSame('placed', $status());
    }

    public function test_t_c_e8_04_09_turning_the_switch_off_ends_the_placement(): void
    {
        $ad = $this->nominated();
        $this->place($ad)->assertCreated();
        $this->assertSame([$ad->id], $this->slider());

        $this->asOwner()->putJson("/api/v1/me/ads/{$ad->id}/home-page", ['show_on_home_page' => false])->assertOk()->assertJsonPath('data.home_page_status', 'not_nominated');

        $this->assertDatabaseMissing('home_placements', ['ad_id' => $ad->id, 'ended_at' => null]);
        $this->assertSame([], $this->slider());
        $this->assertSame(1, $this->audited('home_placement.ended'));
    }

    public function test_t_c_e8_04_10_placement_changes_are_audited(): void
    {
        $ad = $this->nominated();
        $id = $this->place($ad)->assertCreated()->json('data.id');
        $this->assertSame(1, $this->audited('home_placement.created'));

        $this->asAdmin()->putJson(self::PLACEMENTS."/{$id}", ['ends_at' => $this->hour(8)])->assertOk()->assertJsonPath('data.ends_at', $this->hour(8));
        $entry = AuditEntry::query()->where('event', 'home_placement.updated')->sole();
        $this->assertSame($this->admin->id, (int) $entry->actor_id);

        $this->putJson(self::PLACEMENTS.'/order', ['ids' => [$id]])->assertOk();
        $this->putJson(self::PLACEMENTS."/{$id}", ['ends_at' => $this->hour(-1)])->assertStatus(422);
        $this->deleteJson(self::PLACEMENTS."/{$id}")->assertOk()->assertJsonPath('data', null)->assertJsonPath('message', __('messages.home_placement_ended'));
        $this->deleteJson(self::PLACEMENTS."/{$id}")->assertStatus(409);

        $this->assertSame([1, 1, 1], [$this->audited('home_placement.reordered'), $this->audited('home_placement.ended'), $this->audited('home_placement.updated')]);
        $this->assertSame([], $this->slider());
        $this->asAdmin('ads.review')->postJson(self::PLACEMENTS, [])->assertForbidden();
    }

    public function test_t_c_e8_05_01_admin_places_a_free_ad_by_override(): void
    {
        $ad = $this->freeAd();

        $this->place($ad)->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
        $this->override($ad)->assertCreated()->assertJsonPath('data.is_override', true);
        $this->assertSame([$ad->id], $this->slider());
        $this->override(Ad::factory()->paused()->create(['user_id' => $this->owner->id]))->assertStatus(409);
        $this->override($this->nominated(null, ['category_id' => Category::factory()->create(['hidden_at' => now()])->id]))->assertStatus(409);
    }

    public function test_t_c_e8_05_02_override_stays_until_its_end_time(): void
    {
        $ad = $this->freeAd();
        $this->override($ad)->assertCreated();

        $this->travelTo(now()->startOfHour()->addHours(3));
        $this->assertSame([$ad->id], $this->slider());

        $this->travelTo(now()->startOfHour()->addHours(3));
        $this->assertSame([], $this->slider());
    }

    public function test_t_c_e8_05_03_override_survives_a_subscription_end_and_does_not_count(): void
    {
        $subscription = $this->subscription(['home_page_slots' => 1]);
        $paid = $this->nominated($subscription, ['show_on_home_page' => false]);
        $other = $this->nominated($subscription, ['show_on_home_page' => false]);
        $this->override($paid)->assertCreated();

        $this->asOwner()->putJson("/api/v1/me/ads/{$other->id}/home-page", ['show_on_home_page' => true])->assertOk();
        $this->assertSame(1, $this->getJson('/api/v1/me/subscriptions')->json('data.subscriptions.0.home_page_used'));

        $subscription->update(['status' => SubscriptionStatus::Ended, 'ends_at' => now()->subMinute()]);
        $this->assertSame([$paid->id], $this->slider());
    }

    public function test_t_c_e8_05_04_override_on_an_ad_with_a_placement_is_refused(): void
    {
        $paid = $this->nominated();
        $this->place($paid)->assertCreated();
        $this->override($paid)->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');

        $free = $this->freeAd();
        $this->override($free)->assertCreated();
        $this->override($free)->assertStatus(409);
        $this->assertDatabaseCount('home_placements', 2);
    }

    public function test_t_c_e8_05_05_override_is_audited(): void
    {
        $ad = $this->freeAd();
        $this->override($ad)->assertCreated();

        $entry = AuditEntry::query()->where('event', 'home_placement.override_created')->sole();
        $this->assertSame($this->admin->id, (int) $entry->actor_id);
        $this->assertSame(1, $this->audited('home_placement.override_created'));
    }
}
