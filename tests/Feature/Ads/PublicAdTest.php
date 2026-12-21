<?php

namespace Tests\Feature\Ads;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdContactEvent;
use Modules\Catalog\Models\Category;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Locations\Models\Location;
use Modules\Locations\Services\LocationTree;
use Modules\Subscriptions\Models\Subscription;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * TC-E3-09-01, 02, 07 (public part), TC-E3-10-02, 03 and TC-E7-07-01 to 04 (was TC-E2-01-32): `GET /api/v1/ads/{ad}`.
 */
class PublicAdTest extends TestCase
{
    use RefreshDatabase;

    public function test_t_c_e3_09_01_guests_read_public_ads(): void
    {
        $ad = Ad::factory()->live()->create(['title' => 'شقة للايجار في المعادي']);

        $this->getJson("/api/v1/ads/{$ad->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $ad->id)
            ->assertJsonPath('data.title', 'شقة للايجار في المعادي')
            ->assertJsonMissingPath('data.status')
            ->assertJsonStructure(['data' => ['id', 'path', 'title', 'description', 'price', 'category' => ['id', 'name'], 'area', 'contact' => ['has_phone', 'has_whatsapp'], 'values', 'gallery', 'media', 'published_at', 'expires_at']]);
    }

    public function test_t_c_e3_09_02_public_ad_response_has_no_contact_numbers(): void
    {
        $ad = Ad::factory()->live()->create(['phone' => '+201001234567', 'whatsapp' => '+201111234567', 'show_phone' => true, 'show_whatsapp' => true]);

        $response = $this->getJson("/api/v1/ads/{$ad->id}")->assertOk()
            ->assertJsonPath('data.contact.has_phone', true)
            ->assertJsonPath('data.contact.has_whatsapp', true);

        $this->assertStringNotContainsString('1001234567', $response->getContent());
        $this->assertStringNotContainsString('1111234567', $response->getContent());
        $this->assertArrayNotHasKey('phone', $response->json('data.contact'));
    }

    public function test_hidden_flag_makes_has_number_false(): void
    {
        $ad = Ad::factory()->live()->create(['phone' => '+201001234567', 'whatsapp' => '+201111234567', 'show_phone' => true, 'show_whatsapp' => false]);

        $this->getJson("/api/v1/ads/{$ad->id}")
            ->assertJsonPath('data.contact.has_phone', true)
            ->assertJsonPath('data.contact.has_whatsapp', false);
    }

    public function test_t_c_e3_10_02_ad_is_found_by_number_with_any_slug(): void
    {
        $ad = Ad::factory()->live()->create(['title' => 'شقة للايجار']);

        $this->getJson("/api/v1/ads/{$ad->id}")->assertOk()->assertJsonPath('data.path', "/ads/{$ad->id}-شقة-للايجار");
        $this->getJson("/api/v1/ads/{$ad->id}-شقة-للايجار")->assertOk()->assertJsonPath('data.id', $ad->id);
        $this->getJson("/api/v1/ads/{$ad->id}-old-title-x")->assertOk()->assertJsonPath('data.id', $ad->id)->assertJsonPath('data.path', "/ads/{$ad->id}-شقة-للايجار");
        $this->getJson('/api/v1/ads/'.($ad->id + 1000))->assertStatus(404)->assertJsonPath('code', 'http.not_found');
        $this->getJson('/api/v1/ads/abc')->assertStatus(404);
    }

    public function test_t_c_e3_10_03_path_follows_the_approved_title_after_an_edit(): void
    {
        $ad = Ad::factory()->live()->create(['title' => 'عنوان قديم']);
        $oldAddress = "/api/v1/ads/{$ad->id}-عنوان-قديم";

        $ad->update(['title' => 'عنوان جديد']);

        $this->getJson($oldAddress)->assertOk()->assertJsonPath('data.path', "/ads/{$ad->id}-عنوان-جديد");
    }

    public function test_t_c_e3_09_07_only_live_ads_in_date_are_public(): void
    {
        foreach (['pending', 'paused', 'rejected', 'expired', 'suspended'] as $state) {
            $ad = Ad::factory()->{$state}()->create();
            $this->getJson("/api/v1/ads/{$ad->id}")->assertStatus(404);
        }

        $late = Ad::factory()->live()->create(['expires_at' => now()->subMinute()]);
        $this->getJson("/api/v1/ads/{$late->id}")->assertStatus(404);

        $deleted = Ad::factory()->live()->create();
        $deleted->delete();
        $this->getJson("/api/v1/ads/{$deleted->id}")->assertStatus(404);
    }

    public function test_t_c_e7_07_01_ad_page_has_featured_rating_box_and_related_ads_keys(): void
    {
        $plain = Ad::factory()->live()->create();
        $paid = Ad::factory()->inSubscription(Subscription::factory()->create(), 1)->live()->create();

        $this->getJson("/api/v1/ads/{$plain->id}")->assertOk()
            ->assertJsonPath('data.is_featured', false)
            ->assertJsonPath('data.rating', ['ad_stars' => null, 'ad_review_count' => 0, 'advertiser_stars' => null, 'advertiser_review_count' => 0])
            ->assertJsonPath('data.related_ads', []);
        $this->getJson("/api/v1/ads/{$paid->id}")->assertOk()->assertJsonPath('data.is_featured', true);
    }

    public function test_t_c_e7_07_02_ad_page_labels_follow_the_reader_language(): void
    {
        $governorate = Location::factory()->create(['name' => ['ar' => 'القاهرة', 'en' => 'Cairo']]);
        $area = Location::factory()->areaOf($governorate)->create(['name' => ['ar' => 'المعادي', 'en' => 'Maadi']]);
        app(LocationTree::class)->forget();
        $category = Category::factory()->create();
        $category->setTranslation('name', 'ar', 'سيارات')->setTranslation('name', 'en', 'Cars')->save();
        $ad = Ad::factory()->live()->create(['category_id' => $category->id, 'area_id' => $area->id]);

        $en = $this->withHeader('Accept-Language', 'en')->getJson("/api/v1/ads/{$ad->id}")->assertOk()->assertJsonPath('data.category.name', 'Cars');
        $ar = $this->withHeader('Accept-Language', 'ar')->getJson("/api/v1/ads/{$ad->id}")->assertOk()->assertJsonPath('data.category.name', 'سيارات');
        $this->assertSame('Maadi', $en->json('data.area.name'));
        $this->assertSame('القاهرة', $ar->json('data.area.governorate.name'));
    }

    public function test_t_c_e7_07_03_ad_page_never_carries_contact_numbers_for_visitors(): void
    {
        $ad = Ad::factory()->live()->create(['phone' => '+201001234567', 'whatsapp' => '+201111234567', 'show_phone' => true, 'show_whatsapp' => true]);

        $content = $this->getJson("/api/v1/ads/{$ad->id}")->assertOk()->getContent();

        $this->assertStringNotContainsString('1001234567', $content);
        $this->assertStringNotContainsString('1111234567', $content);
        $this->assertStringNotContainsString('"phone"', $content);
        $this->assertStringNotContainsString('"whatsapp"', $content);
    }

    public function test_t_c_e7_07_04_ad_in_hidden_category_or_area_answers_404_to_visitors_and_contact_reveal(): void
    {
        $user = User::factory()->create(['status' => UserStatus::Active]);
        $governorate = Location::factory()->create();
        $area = Location::factory()->areaOf($governorate)->create();
        $main = Category::factory()->create();
        $leaf = Category::factory()->childOf($main)->create();
        $ad = Ad::factory()->live()->create(['category_id' => $leaf->id, 'area_id' => $area->id, 'phone' => '+201001234567', 'show_phone' => true]);

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withToken(JWTAuth::fromUser($user));

        $isPublic = function () use ($ad): void {
            $this->getJson("/api/v1/ads/{$ad->id}")->assertOk();
            $this->postJson("/api/v1/ads/{$ad->id}/contact")->assertOk();
        };
        $isHidden = function () use ($ad): void {
            $this->getJson("/api/v1/ads/{$ad->id}")->assertStatus(404);
            $this->postJson("/api/v1/ads/{$ad->id}/contact")->assertStatus(404);
            $this->postJson("/api/v1/ads/{$ad->id}/contact-events", ['type' => 'call'])->assertStatus(404);
        };

        $isPublic();

        foreach ([$leaf, $main, $area, $governorate] as $hidable) {
            $hidable->update(['hidden_at' => now()]);
            $isHidden();
            $hidable->update(['hidden_at' => null]);
            $isPublic();
        }

        // Only the five reveals on a visible ad were recorded; no hidden call recorded anything.
        $this->assertSame(5, AdContactEvent::query()->count());
    }
}
