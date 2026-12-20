<?php

namespace Tests\Feature\Search;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Modules\Ads\Jobs\ReindexAds;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdFieldValue;
use Modules\Ads\Models\AdMedia;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Models\CategoryFieldOption;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Locations\Models\Location;
use Modules\Locations\Services\LocationTree;
use Modules\Subscriptions\Models\Subscription;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\Support\UsesSearchEngine;
use Tests\TestCase;

/**
 * Epic 7, E7-02 keyword search and E7-06 ad card: `GET /api/v1/ads`. Runs against the real Meilisearch.
 */
class KeywordSearchTest extends TestCase
{
    use RefreshDatabase, UsesSearchEngine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootSearchEngine();
        app(LocationTree::class)->forget();
    }

    protected function tearDown(): void
    {
        $this->tearDownSearchEngine();

        parent::tearDown();
    }

    private function leaf(): Category
    {
        return Category::factory()->childOf(Category::factory()->create())->create();
    }

    /**
     * @return list<int>
     */
    private function searchIds(string $q, array $headers = []): array
    {
        $this->waitForSearch();

        return $this->getJson('/api/v1/ads?'.http_build_query(['q' => $q]), $headers)->assertOk()->json('data.*.id') ?? [];
    }

    public function test_t_c_e7_02_01_search_matches_title_description_and_field_values_in_both_languages(): void
    {
        $leaf = $this->leaf();
        $byTitle = Ad::factory()->live()->create(['category_id' => $leaf->id, 'title' => 'دراجة هوائية للبيع', 'description' => 'حالة ممتازة']);
        $byDescription = Ad::factory()->live()->create(['category_id' => $leaf->id, 'title' => 'اعلان عاجل', 'description' => 'لابتوب مستعمل بحالة جيدة']);
        $byText = Ad::factory()->live()->create(['category_id' => $leaf->id, 'title' => 'ساعة يد', 'description' => 'ساعة رجالي']);
        $byOption = Ad::factory()->live()->create(['category_id' => $leaf->id, 'title' => 'فستان سهرة', 'description' => 'مقاس متوسط']);
        $other = Ad::factory()->live()->create(['category_id' => $leaf->id, 'title' => 'كنبة', 'description' => 'غرفة معيشة']);

        $note = CategoryField::factory()->ofType('short_text')->create(['category_id' => $leaf->id]);
        $choice = CategoryField::factory()->ofType('single_choice')->create(['category_id' => $leaf->id]);
        $option = CategoryFieldOption::factory()->create(['category_field_id' => $choice->id, 'name' => ['ar' => 'أحمر', 'en' => 'Crimson']]);
        AdFieldValue::query()->create(['ad_id' => $byText->id, 'category_field_id' => $note->id, 'value_text' => 'ماركة سيكو']);
        AdFieldValue::query()->create(['ad_id' => $byOption->id, 'category_field_id' => $choice->id, 'option_id' => $option->id]);
        ReindexAds::dispatchSync(adIds: [$byText->id, $byOption->id]);

        $this->assertSame([$byTitle->id], $this->searchIds('دراجة'));
        $this->assertSame([$byDescription->id], $this->searchIds('لابتوب'));
        $this->assertSame([$byText->id], $this->searchIds('سيكو'));
        $this->assertSame([$byOption->id], $this->searchIds('أحمر'));
        $this->assertSame([$byOption->id], $this->searchIds('crimson'));
        $this->assertNotContains($other->id, $this->searchIds('دراجة'));
    }

    public function test_t_c_e7_02_04_spelling_variants_return_the_same_ads_on_real_arabic_samples(): void
    {
        $leaf = $this->leaf();
        $ahmed = Ad::factory()->live()->create(['category_id' => $leaf->id, 'title' => 'دروس خصوصية مع أحمد', 'description' => 'خبرة عشر سنوات']);
        $school = Ad::factory()->live()->create(['category_id' => $leaf->id, 'title' => 'مدرسة دولية للبيع', 'description' => 'في التجمع الخامس']);
        $ali = Ad::factory()->live()->create(['category_id' => $leaf->id, 'title' => 'سيارة مملوكة لـ علي', 'description' => 'ترخيص ساري']);
        $flat = Ad::factory()->live()->create(['category_id' => $leaf->id, 'title' => 'شقة ٣ غرف للإيجار', 'description' => 'الدور الثالث']);
        $voweled = Ad::factory()->live()->create(['category_id' => $leaf->id, 'title' => 'مُهَنْدِس كَهْرَبَاء', 'description' => 'صيانة منزلية']);

        $groups = [
            $ahmed->id => ['احمد', 'أحمد', 'إحمد', 'أَحْمَد'],
            $school->id => ['مدرسة', 'مدرسه', 'مَدْرَسَة'],
            $ali->id => ['علي', 'على', 'عَلِيّ'],
            $flat->id => ['شقة', 'شقه', 'الإيجار', 'للايجار', '٣ غرف', '3 غرف', '۳ غرف'],
            $voweled->id => ['مهندس', 'مُهَنْدِس', 'كهرباء', 'كهرباء'],
        ];

        foreach ($groups as $expected => $variants) {
            foreach ($variants as $variant) {
                $this->assertContains($expected, $this->searchIds($variant), "«{$variant}» must find ad {$expected}");
            }
        }

        $this->assertEqualsCanonicalizing($this->searchIds('احمد'), $this->searchIds('أحمد'));
        $this->assertEqualsCanonicalizing($this->searchIds('مدرسة'), $this->searchIds('مدرسه'));
        $this->assertEqualsCanonicalizing($this->searchIds('علي'), $this->searchIds('على'));
    }

    public function test_t_c_e7_02_05_results_are_ordered_by_relevance(): void
    {
        $leaf = $this->leaf();
        $descriptionOnly = Ad::factory()->live()->create(['category_id' => $leaf->id, 'title' => 'اعلان مميز', 'description' => 'سيارة تويوتا بحالة ممتازة', 'published_at' => now()->subHour()]);
        $oneWord = Ad::factory()->live()->create(['category_id' => $leaf->id, 'title' => 'سيارة للبيع', 'description' => 'موديل حديث', 'published_at' => now()->subHours(2)]);
        $titleBoth = Ad::factory()->live()->create(['category_id' => $leaf->id, 'title' => 'سيارة تويوتا كورولا', 'description' => 'فابريكا', 'published_at' => now()->subDays(3)]);

        $this->assertSame([$titleBoth->id, $descriptionOnly->id, $oneWord->id], $this->searchIds('سيارة تويوتا'));
    }

    public function test_without_a_word_the_newest_ad_comes_first_and_per_page_is_limited_to_100(): void
    {
        $leaf = $this->leaf();
        $old = Ad::factory()->live()->create(['category_id' => $leaf->id, 'published_at' => now()->subDays(3)]);
        $new = Ad::factory()->live()->create(['category_id' => $leaf->id, 'published_at' => now()->subHour()]);
        Ad::factory()->pending()->create(['category_id' => $leaf->id]);
        $this->waitForSearch();

        $this->getJson('/api/v1/ads?per_page=1')->assertOk()
            ->assertJsonPath('data.0.id', $new->id)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.last_page', 2);
        $this->getJson('/api/v1/ads?per_page=1&page=2')->assertOk()->assertJsonPath('data.0.id', $old->id);
        $this->getJson('/api/v1/ads?per_page=100')->assertOk()->assertJsonPath('meta.per_page', 100);
        $this->getJson('/api/v1/ads?per_page=101')->assertStatus(422)->assertJsonPath('code', 'validation.failed');
        $this->getJson('/api/v1/ads?per_page=0')->assertStatus(422)->assertJsonPath('code', 'validation.failed');
    }

    public function test_t_c_e7_02_06_results_carry_card_data_and_no_contact_details(): void
    {
        $ad = Ad::factory()->live()->create([
            'category_id' => $this->leaf()->id,
            'title' => 'ثلاجة سامسونج',
            'phone' => '+201001234567',
            'whatsapp' => '+201111234567',
            'show_phone' => true,
            'show_whatsapp' => true,
        ]);
        $this->waitForSearch();

        $response = $this->getJson('/api/v1/ads?q=ثلاجة')->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.id', $ad->id)
            ->assertJsonStructure(['data' => [['id', 'path', 'title', 'price', 'image', 'area', 'governorate', 'published_at', 'is_featured', 'is_new']], 'meta' => ['page', 'per_page', 'total', 'last_page'], 'request_id']);

        $this->assertSame(['id', 'path', 'title', 'price', 'image', 'area', 'governorate', 'published_at', 'is_featured', 'is_new'], array_keys($response->json('data.0')));
        $this->assertStringNotContainsString('1001234567', $response->getContent());
        $this->assertStringNotContainsString('1111234567', $response->getContent());
        $this->assertStringNotContainsStringIgnoringCase('phone', $response->getContent());
        $this->assertStringNotContainsStringIgnoringCase('whatsapp', $response->getContent());
    }

    public function test_t_c_e7_02_07_search_answers_503_with_retry_after_when_the_engine_is_down(): void
    {
        $this->useSearchHost('http://127.0.0.1:1');
        $started = microtime(true);

        foreach (['/api/v1/ads?q=شقة', '/api/v1/ads'] as $url) {
            foreach (['ar' => 'البحث غير متاح', 'en' => 'Search is unavailable right now. Please try again shortly.'] as $language => $message) {
                $this->getJson($url, ['Accept-Language' => $language])
                    ->assertStatus(503)
                    ->assertHeader('Retry-After', '30')
                    ->assertJsonPath('success', false)
                    ->assertJsonPath('code', 'search.unavailable')
                    ->assertJsonPath('message', fn (string $text): bool => str_contains($text, $message));
            }
        }

        $this->assertLessThan(10, microtime(true) - $started);
    }

    public function test_t_c_e7_02_10_a_lost_index_answers_503_but_an_empty_index_answers_an_empty_page(): void
    {
        $this->dropSearchIndexes();

        foreach (['/api/v1/ads?q=شقة', '/api/v1/ads'] as $url) {
            $this->getJson($url)->assertStatus(503)->assertHeader('Retry-After', '30')->assertJsonPath('code', 'search.unavailable');
        }

        Artisan::call('scout:sync-index-settings');
        $this->waitForSearch();

        $this->getJson('/api/v1/ads?q=شقة')->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/ads')->assertOk()->assertJsonPath('data', []);
    }

    public function test_t_c_e7_02_08_ad_page_account_and_payments_work_while_search_is_down(): void
    {
        $ad = Ad::factory()->live()->create(['category_id' => $this->leaf()->id]);
        $user = User::factory()->create(['status' => UserStatus::Active]);
        $this->useSearchHost('http://127.0.0.1:1');

        $this->getJson("/api/v1/ads/{$ad->id}")->assertOk()->assertJsonPath('data.id', $ad->id);
        $this->getJson('/api/v1/packages')->assertOk();

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $headers = ['Authorization' => 'Bearer '.JWTAuth::fromUser($user)];
        $this->getJson('/api/v1/me/ads', $headers)->assertOk();
        $this->getJson('/api/v1/payment-methods', $headers)->assertOk();
        $this->getJson('/api/v1/me/payment-requests', $headers)->assertOk();
    }

    public function test_t_c_e7_06_01_result_has_card_fields_and_nulls_for_missing_price_or_image(): void
    {
        $governorate = Location::factory()->create(['name' => ['ar' => 'القاهرة', 'en' => 'Cairo']]);
        $area = Location::factory()->areaOf($governorate)->create(['name' => ['ar' => 'المعادي', 'en' => 'Maadi']]);
        app(LocationTree::class)->forget();
        $leaf = $this->leaf();
        $full = Ad::factory()->live()->create(['category_id' => $leaf->id, 'area_id' => $area->id, 'title' => 'مكتب خشب', 'price' => 1200, 'published_at' => now()->subHour()]);
        $bare = Ad::factory()->live()->create(['category_id' => $leaf->id, 'area_id' => $area->id, 'title' => 'كرسي', 'price' => null, 'published_at' => now()->subDays(2)]);
        AdMedia::query()->create(['ad_id' => $full->id, 'category_field_id' => null, 'kind' => 'image', 'path' => 'ads/second.jpg', 'position' => 2]);
        AdMedia::query()->create(['ad_id' => $full->id, 'category_field_id' => null, 'kind' => 'image', 'path' => 'ads/first.jpg', 'position' => 1]);
        $this->waitForSearch();

        $cards = collect($this->getJson('/api/v1/ads', ['Accept-Language' => 'ar'])->assertOk()->json('data'))->keyBy('id');

        $this->assertSame($full->id, $cards[$full->id]['id']);
        $this->assertSame("/ads/{$full->id}-مكتب-خشب", urldecode($cards[$full->id]['path']));
        $this->assertSame('مكتب خشب', $cards[$full->id]['title']);
        $this->assertSame(1200, $cards[$full->id]['price']);
        $this->assertSame(Storage::disk('media')->url('ads/first.jpg'), $cards[$full->id]['image']);
        $this->assertSame('المعادي', $cards[$full->id]['area']);
        $this->assertSame('القاهرة', $cards[$full->id]['governorate']);
        $this->assertSame($full->published_at->toIso8601String(), $cards[$full->id]['published_at']);
        $this->assertNull($cards[$bare->id]['price']);
        $this->assertNull($cards[$bare->id]['image']);
    }

    public function test_t_c_e7_06_02_long_arabic_title_and_location_names_in_the_reader_language(): void
    {
        $governorate = Location::factory()->create(['name' => ['ar' => 'الإسكندرية', 'en' => 'Alexandria']]);
        $area = Location::factory()->areaOf($governorate)->create(['name' => ['ar' => 'سموحة', 'en' => null]]);
        app(LocationTree::class)->forget();
        $title = str_repeat('شقة فاخرة للإيجار بإطلالة بحرية مباشرة ', 3);
        $ad = Ad::factory()->live()->create(['category_id' => $this->leaf()->id, 'area_id' => $area->id, 'title' => trim($title)]);
        $this->waitForSearch();

        $this->getJson('/api/v1/ads', ['Accept-Language' => 'ar'])->assertOk()
            ->assertJsonPath('data.0.title', trim($title))
            ->assertJsonPath('data.0.area', 'سموحة')
            ->assertJsonPath('data.0.governorate', 'الإسكندرية');
        $this->getJson('/api/v1/ads', ['Accept-Language' => 'en'])->assertOk()
            ->assertJsonPath('data.0.id', $ad->id)
            ->assertJsonPath('data.0.area', 'سموحة')
            ->assertJsonPath('data.0.governorate', 'Alexandria');
    }

    public function test_t_c_e7_06_03_featured_and_new_badges_follow_subscription_and_24_hours(): void
    {
        $leaf = $this->leaf();
        $subscription = Subscription::factory()->create();
        $paidNew = Ad::factory()->inSubscription($subscription, 1)->live()->create(['category_id' => $leaf->id, 'published_at' => now()->subHours(23)]);
        $freeOld = Ad::factory()->live()->create(['category_id' => $leaf->id, 'published_at' => now()->subHours(25)]);
        $this->waitForSearch();

        $cards = collect($this->getJson('/api/v1/ads')->assertOk()->json('data'))->keyBy('id');

        $this->assertTrue($cards[$paidNew->id]['is_featured']);
        $this->assertTrue($cards[$paidNew->id]['is_new']);
        $this->assertFalse($cards[$freeOld->id]['is_featured']);
        $this->assertFalse($cards[$freeOld->id]['is_new']);
    }
}
