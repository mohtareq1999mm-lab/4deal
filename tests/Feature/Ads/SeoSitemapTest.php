<?php

namespace Tests\Feature\Ads;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Ads\Models\Ad;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryTree;
use Modules\Locations\Models\Location;
use Modules\Locations\Services\LocationTree;
use Tests\TestCase;

/**
 * Epic 8, E8-08 (TC-E8-08-01 to 06): category address, `seo` data and the daily sitemap.
 */
class SeoSitemapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        app(CategoryTree::class)->forget();
        app(LocationTree::class)->forget();
    }

    private function sitemap(string $name = 'sitemap.xml'): string
    {
        return Storage::disk('public')->get($name);
    }

    public function test_t_c_e8_08_01_ad_and_category_responses_have_seo_title_and_description(): void
    {
        $governorate = Location::factory()->create();
        $area = Location::factory()->areaOf($governorate)->create(['name' => ['ar' => 'المعادي', 'en' => 'Maadi']]);
        $category = Category::factory()->create(['name' => ['ar' => 'سيارات', 'en' => 'Cars']]);
        $ad = Ad::factory()->live()->create(['title' => 'تويوتا كورولا', 'price' => 250000, 'area_id' => $area->id, 'category_id' => $category->id]);

        $arabic = $this->getJson("/api/v1/ads/{$ad->id}", ['Accept-Language' => 'ar'])->assertOk();
        $this->assertStringContainsString('تويوتا كورولا', $arabic->json('data.seo.title'));
        $this->assertStringContainsString('المعادي', $arabic->json('data.seo.description'));
        $this->assertStringContainsString('250,000', $arabic->json('data.seo.description'));

        $english = $this->getJson("/api/v1/ads/{$ad->id}", ['Accept-Language' => 'en'])->assertOk();
        $this->assertStringContainsString('Maadi', $english->json('data.seo.description'));
        $this->assertStringContainsString('EGP', $english->json('data.seo.description'));

        $this->getJson("/api/v1/categories/{$category->id}", ['Accept-Language' => 'ar'])->assertOk()
            ->assertJsonPath('data.seo.title', 'سيارات')
            ->assertJsonStructure(['data' => ['seo' => ['title', 'description']]]);
        $this->getJson('/api/v1/categories', ['Accept-Language' => 'en'])->assertOk()
            ->assertJsonPath('data.0.seo.title', 'Cars');
    }

    public function test_t_c_e8_08_02_category_slug_from_the_arabic_name(): void
    {
        $category = Category::factory()->create(['name' => ['ar' => 'شقق للإيجار!', 'en' => 'Flats for rent']]);

        $this->getJson("/api/v1/categories/{$category->id}")->assertOk()
            ->assertJsonPath('data.path', "/categories/{$category->id}-شقق-للإيجار");
        $this->getJson('/api/v1/categories')->assertOk()
            ->assertJsonPath('data.0.path', "/categories/{$category->id}-شقق-للإيجار");
    }

    public function test_t_c_e8_08_03_wrong_category_slug_resolves_by_id(): void
    {
        $category = Category::factory()->create(['name' => ['ar' => 'سيارات', 'en' => 'Cars']]);
        $hidden = Category::factory()->hidden()->create();

        $this->getJson("/api/v1/categories/{$category->id}-old-name")->assertOk()
            ->assertJsonPath('data.id', $category->id)
            ->assertJsonPath('data.path', "/categories/{$category->id}-سيارات");
        $this->getJson('/api/v1/categories/'.($category->id + 1000))->assertStatus(404)->assertJsonPath('code', 'http.not_found');
        $this->getJson("/api/v1/categories/{$hidden->id}")->assertStatus(404);
        $this->getJson('/api/v1/categories/abc')->assertStatus(404);
    }

    public function test_t_c_e8_08_04_sitemap_lists_only_live_visible_ads_and_visible_categories(): void
    {
        config(['app.frontend_url' => 'https://front.test']);
        $visible = Category::factory()->create(['name' => ['ar' => 'سيارات', 'en' => 'Cars']]);
        $hidden = Category::factory()->hidden()->create();
        $underHidden = Category::factory()->childOf($hidden)->create();
        $live = Ad::factory()->live()->create(['title' => 'تويوتا', 'category_id' => $visible->id]);
        $paused = Ad::factory()->paused()->create(['category_id' => $visible->id]);
        $expired = Ad::factory()->expired()->create(['category_id' => $visible->id]);
        $suspended = Ad::factory()->suspended()->create(['category_id' => $visible->id]);
        $inHiddenCategory = Ad::factory()->live()->create(['category_id' => $underHidden->id]);
        $hiddenArea = Location::factory()->hidden()->create();
        $inHiddenArea = Ad::factory()->live()->create(['category_id' => $visible->id, 'area_id' => $hiddenArea->id]);

        $this->artisan('sitemap:build')->assertSuccessful();

        $index = $this->sitemap();
        $this->assertStringContainsString('<sitemapindex', $index);
        $this->assertStringContainsString('<loc>https://front.test/sitemap-categories.xml</loc>', $index);
        $this->assertStringContainsString('<loc>https://front.test/sitemap-ads-1.xml</loc>', $index);

        $ads = $this->sitemap('sitemap-ads-1.xml');
        $this->assertStringContainsString("https://front.test/ads/{$live->id}-تويوتا", $ads);

        foreach ([$paused, $expired, $suspended, $inHiddenCategory, $inHiddenArea] as $notListed) {
            $this->assertStringNotContainsString("/ads/{$notListed->id}-", $ads);
            $this->assertStringNotContainsString("/ads/{$notListed->id}<", $ads);
        }

        $categories = $this->sitemap('sitemap-categories.xml');
        $this->assertStringContainsString("https://front.test/categories/{$visible->id}-سيارات", $categories);
        $this->assertStringNotContainsString("/categories/{$hidden->id}", $categories);
        $this->assertStringNotContainsString("/categories/{$underHidden->id}", $categories);
    }

    public function test_t_c_e8_08_05_sitemap_splits_at_50000_urls(): void
    {
        $this->assertSame(50000, config('app.sitemap_max_urls'));

        config(['app.sitemap_max_urls' => 2]);
        Ad::factory()->live()->count(5)->create();

        $this->artisan('sitemap:build')->assertSuccessful();

        $index = $this->sitemap();

        foreach ([1, 2, 3] as $chunk) {
            $this->assertStringContainsString("sitemap-ads-$chunk.xml", $index);
            $this->assertLessThanOrEqual(2, substr_count($this->sitemap("sitemap-ads-$chunk.xml"), '<url>'));
        }

        $this->assertStringNotContainsString('sitemap-ads-4.xml', $index);
        $this->assertSame(5, substr_count($this->sitemap('sitemap-ads-1.xml').$this->sitemap('sitemap-ads-2.xml').$this->sitemap('sitemap-ads-3.xml'), '<url>'));

        Ad::query()->limit(3)->delete();
        $this->artisan('sitemap:build')->assertSuccessful();
        Storage::disk('public')->assertMissing('sitemap-ads-2.xml');
        Storage::disk('public')->assertMissing('sitemap-ads-3.xml');
    }

    public function test_t_c_e8_08_06_public_ad_responses_have_no_contact_details(): void
    {
        $ad = Ad::factory()->live()->create(['phone' => '+201001234567', 'whatsapp' => '+201111234567', 'show_phone' => true, 'show_whatsapp' => true]);

        $response = $this->getJson("/api/v1/ads/{$ad->id}")->assertOk();

        $this->assertStringNotContainsString('1001234567', $response->getContent());
        $this->assertStringNotContainsString('1111234567', $response->getContent());
        $this->assertNotNull($response->json('data.seo.description'));

        $this->artisan('sitemap:build')->assertSuccessful();
        $this->assertStringNotContainsString('1001234567', $this->sitemap('sitemap-ads-1.xml'));
    }
}
