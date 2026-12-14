<?php

namespace Tests\Feature\Ads;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Ads\Models\Ad;
use Modules\Catalog\Models\Category;
use Tests\TestCase;

/**
 * TC-E3-09-01, 02, 07 (public part), TC-E3-10-02, 03 and TC-E2-01-32: `GET /api/v1/ads/{ad}`.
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

    public function test_t_c_e2_01_32_ad_page_shows_real_name_of_hidden_category(): void
    {
        $category = Category::factory()->hidden()->create(['name' => ['ar' => 'سيارات مخفية', 'en' => 'Hidden cars']]);
        $ad = Ad::factory()->live()->create(['category_id' => $category->id]);

        $this->getJson("/api/v1/ads/{$ad->id}")
            ->assertOk()
            ->assertJsonPath('data.category.id', $category->id)
            ->assertJsonPath('data.category.name', 'Hidden cars');
        $this->getJson("/api/v1/ads/{$ad->id}", ['Accept-Language' => 'ar'])->assertJsonPath('data.category.name', 'سيارات مخفية');
    }
}
