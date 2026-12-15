<?php

namespace Tests\Feature\Ads;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdRevision;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Services\CategoryTree;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Locations\Services\LocationTree;
use Modules\Settings\Settings;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * TC-E3-03-06, 07, 09, 10, 11, 12, 14 and TC-E2-01-31 (renewal): `POST /api/v1/me/ads/{ad}/renew`.
 */
class RenewAdTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Category $main;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00:00', 'UTC'));
        $this->main = Category::factory()->create();
        $this->category = Category::factory()->childOf($this->main)->create();
        app(CategoryTree::class)->forget();
        app(LocationTree::class)->forget();
        $this->user = User::factory()->create(['status' => UserStatus::Active]);
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withToken(JWTAuth::fromUser($this->user));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function expiredAd(array $attributes = []): Ad
    {
        return Ad::factory()->expired()->create($attributes + [
            'user_id' => $this->user->id,
            'category_id' => $this->category->id,
            'published_at' => '2026-11-10 12:00:00',
            'expires_at' => '2026-11-20 21:59:59',
        ]);
    }

    public function test_t_c_e3_03_09_renew_before_one_month_is_refused_with_the_date(): void
    {
        $ad = $this->expiredAd(['published_at' => '2026-12-05 12:00:00']);

        $this->postJson("/api/v1/me/ads/{$ad->id}/renew")
            ->assertStatus(409)
            ->assertJsonPath('code', 'ads.renew_not_yet')
            ->assertJsonPath('errors.renewable_at', CarbonImmutable::parse('2026-12-05 12:00:00', 'UTC')->setTimezone('Africa/Cairo')->addMonthNoOverflow()->toIso8601String());
        $this->assertSame(AdStatus::Expired, $ad->fresh()->status);
    }

    public function test_t_c_e3_03_10_renew_after_one_month_goes_live_without_review_or_slot(): void
    {
        app(Settings::class)->set('free_ad_slots', 1);
        $ad = $this->expiredAd();

        $this->getJson('/api/v1/me/allowance')->assertJsonPath('data.used', 1)->assertJsonPath('data.free', 0);

        $this->postJson("/api/v1/me/ads/{$ad->id}/renew")->assertOk()->assertJsonPath('data.status', 'live')->assertJsonPath('data.renewable_at', null);

        $this->assertSame(AdStatus::Live, $ad->fresh()->status);
        $this->assertSame(0, AdRevision::query()->count());
        $this->getJson('/api/v1/me/allowance')->assertJsonPath('data.used', 1);
    }

    public function test_t_c_e3_03_06_duration_starts_at_publication_and_ends_at_cairo_day_end(): void
    {
        $ad = $this->expiredAd();

        $this->postJson("/api/v1/me/ads/{$ad->id}/renew")->assertOk();

        $fresh = $ad->fresh();
        $this->assertTrue($fresh->published_at->equalTo(now()));
        $this->assertSame('2026-12-24 23:59:59', $fresh->expires_at->setTimezone('Africa/Cairo')->format('Y-m-d H:i:s'));
    }

    public function test_t_c_e3_03_07_duration_change_applies_to_new_publications_only(): void
    {
        $live = Ad::factory()->live()->create(['expires_at' => '2026-12-20 21:59:59', 'category_id' => $this->category->id]);
        app(Settings::class)->set('free_ad_duration_days', 30);
        $ad = $this->expiredAd();

        $this->assertSame('2026-12-20 21:59:59', $live->fresh()->expires_at->format('Y-m-d H:i:s'));

        $this->postJson("/api/v1/me/ads/{$ad->id}/renew")->assertOk();
        $this->assertSame('2027-01-13 23:59:59', $ad->fresh()->expires_at->setTimezone('Africa/Cairo')->format('Y-m-d H:i:s'));
    }

    public function test_t_c_e3_03_11_renew_needs_edit_when_required_field_missing(): void
    {
        $ad = $this->expiredAd();
        $field = CategoryField::factory()->for($this->main)->ofType('short_text')->create(['is_required' => true]);
        app(CategoryTree::class)->forget();

        $this->postJson("/api/v1/me/ads/{$ad->id}/renew")
            ->assertStatus(422)
            ->assertJsonPath('code', 'ads.needs_edit')
            ->assertJsonStructure(['errors' => ['fields' => ['values.'.$field->id]]]);
        $this->assertSame(AdStatus::Expired, $ad->fresh()->status);
    }

    public function test_t_c_e3_03_12_renew_is_refused_when_renewal_is_off(): void
    {
        app(Settings::class)->set('free_allowance_renews_monthly', false);
        $ad = $this->expiredAd();

        $this->postJson("/api/v1/me/ads/{$ad->id}/renew")->assertStatus(409)->assertJsonPath('code', 'ads.renewal_disabled');
        $this->assertSame(AdStatus::Expired, $ad->fresh()->status);
    }

    public function test_t_c_e3_03_14_renew_with_open_revision_is_refused(): void
    {
        $ad = $this->expiredAd();
        AdRevision::factory()->create(['ad_id' => $ad->id, 'category_id' => $ad->category_id]);

        $this->postJson("/api/v1/me/ads/{$ad->id}/renew")->assertStatus(409)->assertJsonPath('code', 'ads.revision_pending');
    }

    public function test_renew_refuses_an_ad_that_is_not_expired_or_not_yours(): void
    {
        $live = Ad::factory()->live()->create(['user_id' => $this->user->id, 'category_id' => $this->category->id]);
        $other = $this->expiredAd(['user_id' => User::factory()->create()->id]);

        $this->postJson("/api/v1/me/ads/{$live->id}/renew")->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
        $this->postJson("/api/v1/me/ads/{$other->id}/renew")->assertNotFound();
    }

    public function test_t_c_e2_01_31_renewal_in_hidden_category_is_refused(): void
    {
        $hidden = Category::factory()->childOf($this->main)->hidden()->create();
        $ad = $this->expiredAd(['category_id' => $hidden->id]);

        $this->postJson("/api/v1/me/ads/{$ad->id}/renew")->assertStatus(422)->assertJsonPath('code', 'catalog.category_not_postable');
        $this->assertSame(AdStatus::Expired, $ad->fresh()->status);
    }
}
