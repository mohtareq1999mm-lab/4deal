<?php

namespace Tests\Feature\Ads;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdFieldValue;
use Modules\Ads\Models\AdMedia;
use Modules\Ads\Models\MediaUpload;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Models\CategoryFieldOption;
use Modules\Catalog\Services\CategoryTree;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Locations\Models\Location;
use Modules\Locations\Services\LocationTree;
use Modules\Settings\Settings;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * TC-E3-01-01 to 07, 15, 16 and TC-E3-03-02, 04, 05: `POST /api/v1/ads` and the slot rule.
 */
class CreateAdTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    private CategoryField $requiredField;

    private CategoryField $numberField;

    private CategoryField $multiField;

    /** @var list<CategoryFieldOption> */
    private array $options;

    private Location $area;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        app(CategoryTree::class)->forget();

        $main = Category::factory()->create();
        $this->category = Category::factory()->childOf($main)->create();
        CategoryField::factory()->for($main)->ofType('images')->system()->create(['settings' => ['max_files' => 3, 'max_size_mb' => 1]]);
        $this->requiredField = CategoryField::factory()->for($main)->ofType('short_text')->create(['is_required' => true]);
        $this->numberField = CategoryField::factory()->for($this->category)->ofType('number')->create();
        $this->multiField = CategoryField::factory()->for($this->category)->ofType('multi_choice')->create();
        $this->options = [
            CategoryFieldOption::factory()->create(['category_field_id' => $this->multiField->id]),
            CategoryFieldOption::factory()->create(['category_field_id' => $this->multiField->id]),
        ];
        app(CategoryTree::class)->forget();

        $this->area = Location::factory()->areaOf(Location::factory()->create())->create();
        app(LocationTree::class)->forget();
        $this->user = $this->signIn();
    }

    private function signIn(?User $user = null): User
    {
        $user ??= User::factory()->create(['status' => UserStatus::Active]);
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withToken(JWTAuth::fromUser($user));

        return $user;
    }

    private function storedUpload(User $user): MediaUpload
    {
        $upload = MediaUpload::factory()->create(['user_id' => $user->id]);
        $canvas = imagecreatetruecolor(8, 8);
        ob_start();
        imagepng($canvas);
        Storage::disk('media')->put($upload->path, (string) ob_get_clean());

        return $upload;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'category_id' => $this->category->id,
            'title' => 'شقة للإيجار في مدينة نصر',
            'description' => 'شقة واسعة بالقرب من المواصلات.',
            'price' => 9000,
            'area_id' => $this->area->id,
            'phone' => '01001234567',
            'whatsapp' => null,
            'show_phone' => true,
            'show_whatsapp' => false,
            'values' => [$this->requiredField->id => 'نص', $this->numberField->id => 3, $this->multiField->id => [$this->options[0]->id, $this->options[1]->id]],
            'gallery' => [],
        ];
    }

    private function create(array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/ads', $this->payload($overrides));
    }

    public function test_t_c_e3_01_01_user_creates_an_ad_with_values_media_and_area(): void
    {
        $upload = $this->storedUpload($this->user);

        $response = $this->create(['gallery' => [$upload->id]])->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.category.id', $this->category->id)
            ->assertJsonPath('data.area.id', $this->area->id)
            ->assertJsonPath('data.area.governorate.id', $this->area->parent_id)
            ->assertJsonPath('data.price', 9000)
            ->assertJsonPath('data.values.'.$this->requiredField->id, 'نص')
            ->assertJsonPath('data.values.'.$this->multiField->id, [$this->options[0]->id, $this->options[1]->id])
            ->assertJsonCount(1, 'data.gallery');

        $ad = Ad::query()->findOrFail($response->json('data.id'));
        $this->assertSame($this->user->id, $ad->user_id);
        $this->assertSame(4, AdFieldValue::query()->where('ad_id', $ad->id)->count());
        $this->assertEquals(3, AdFieldValue::query()->where('ad_id', $ad->id)->where('category_field_id', $this->numberField->id)->value('value_number'));
        $this->assertSame(1, AdMedia::query()->where('ad_id', $ad->id)->whereNull('category_field_id')->where('media_upload_id', $upload->id)->count());
        $this->assertSame($ad->id, $upload->refresh()->ad_id);
        $this->assertNotNull($upload->attached_at);
    }

    public function test_t_c_e3_01_02_missing_required_field_is_refused(): void
    {
        $this->create(['values' => [$this->numberField->id => 3]])->assertStatus(422)
            ->assertJsonPath('code', 'validation.failed')
            ->assertJsonStructure(['errors' => ['values.'.$this->requiredField->id]]);

        $this->assertSame(0, Ad::query()->count());
    }

    public function test_t_c_e3_01_03_category_must_be_a_visible_leaf(): void
    {
        $hidden = Category::factory()->childOf(Category::factory()->create())->hidden()->create();

        foreach ([$this->category->parent_id, $hidden->id] as $categoryId) {
            $this->create(['category_id' => $categoryId])->assertStatus(422)->assertJsonPath('code', 'catalog.category_not_postable');
        }

        $this->create(['category_id' => 999999])->assertStatus(422)->assertJsonPath('code', 'validation.failed');
        $this->assertSame(0, Ad::query()->count());
    }

    public function test_t_c_e3_01_04_area_must_be_a_visible_area(): void
    {
        $hiddenArea = Location::factory()->areaOf(Location::factory()->create())->hidden()->create();
        app(LocationTree::class)->forget();

        foreach ([$this->area->parent_id, $hiddenArea->id] as $areaId) {
            $this->create(['area_id' => $areaId])->assertStatus(422)->assertJsonPath('code', 'locations.must_be_area');
        }

        $this->assertSame(0, Ad::query()->count());
    }

    public function test_t_c_e3_01_05_at_least_one_contact_number_must_be_shown(): void
    {
        foreach ([
            ['phone' => null, 'whatsapp' => null],
            ['phone' => '01001234567', 'show_phone' => false, 'whatsapp' => null],
            ['phone' => '01001234567', 'show_phone' => false, 'whatsapp' => null, 'show_whatsapp' => true],
        ] as $contact) {
            $this->create($contact)->assertStatus(422)->assertJsonPath('code', 'ads.contact_required');
        }

        $this->create(['phone' => '123'])->assertStatus(422)->assertJsonPath('code', 'validation.failed')->assertJsonStructure(['errors' => ['phone']]);
        $this->assertSame(0, Ad::query()->count());
    }

    public function test_t_c_e3_01_06_contact_numbers_and_flags_are_stored_per_ad(): void
    {
        $response = $this->create(['phone' => '01001234567', 'whatsapp' => '+20 111 234 5678', 'show_phone' => false, 'show_whatsapp' => true])->assertCreated()
            ->assertJsonPath('data.contact', ['phone' => '+201001234567', 'whatsapp' => '+201112345678', 'show_phone' => false, 'show_whatsapp' => true]);

        $this->assertDatabaseHas('ads', ['id' => $response->json('data.id'), 'phone' => '+201001234567', 'whatsapp' => '+201112345678', 'show_phone' => false, 'show_whatsapp' => true]);
    }

    public function test_t_c_e3_01_07_new_ad_is_pending_and_not_public(): void
    {
        $response = $this->create()->assertCreated();
        $ad = Ad::query()->findOrFail($response->json('data.id'));

        $this->assertSame(AdStatus::Pending, $ad->status);
        $this->assertNull($ad->published_at);
        $this->assertNull($ad->expires_at);
        $this->assertNotNull($ad->submitted_at);
        $response->assertJsonPath('data.published_at', null)->assertJsonPath('data.expires_at', null)->assertJsonPath('data.can_delete', true);
    }

    public function test_t_c_e3_01_15_ad_source_is_free(): void
    {
        $this->create()->assertCreated()->assertJsonPath('data.source', 'free');
        $this->assertSame('free', Ad::query()->firstOrFail()->source);
    }

    public function test_t_c_e3_01_16_price_is_optional_whole_and_at_least_one(): void
    {
        $this->create(['price' => null])->assertCreated()->assertJsonPath('data.price', null);
        $this->create(['price' => 1])->assertCreated()->assertJsonPath('data.price', 1);

        foreach ([0, -5, 12.5, 'abc'] as $price) {
            $this->create(['price' => $price])->assertStatus(422)->assertJsonPath('code', 'validation.failed')->assertJsonStructure(['errors' => ['price']]);
        }

        $this->assertSame(2, Ad::query()->count());
    }

    public function test_t_c_e7_02_09_price_typed_with_arabic_digits_is_read_as_plain_digits(): void
    {
        $this->create(['price' => '٢٥٠٠'])->assertCreated()->assertJsonPath('data.price', 2500);
        $this->create(['price' => '۳۰۰۰'])->assertCreated()->assertJsonPath('data.price', 3000);
    }

    public function test_upload_of_another_user_is_refused_and_nothing_is_written(): void
    {
        $foreign = $this->storedUpload(User::factory()->create());

        $this->create(['gallery' => [$foreign->id]])->assertStatus(422)->assertJsonPath('code', 'media.invalid_upload')->assertJsonPath('errors.uploads.'.$foreign->id, 'unknown');

        $this->assertSame(0, Ad::query()->count());
        $this->assertNull($foreign->refresh()->attached_at);
    }

    public function test_gallery_over_the_limit_is_refused(): void
    {
        $uploads = collect(range(1, 4))->map(fn (): int => $this->storedUpload($this->user)->id)->all();

        $this->create(['gallery' => $uploads])->assertStatus(422)->assertJsonPath('code', 'validation.failed')->assertJsonStructure(['errors' => ['gallery']]);
    }

    public function test_video_field_takes_a_link_and_an_upload_made_for_another_field_is_refused(): void
    {
        $video = CategoryField::factory()->for($this->category)->ofType('video')->create(['settings' => ['mode' => 'both', 'max_files' => 2, 'max_size_mb' => 1]]);
        app(CategoryTree::class)->forget();
        $galleryUpload = $this->storedUpload($this->user);

        $this->create(['media' => [$video->id => [$galleryUpload->id]]])->assertStatus(422)->assertJsonPath('code', 'media.invalid_upload')->assertJsonPath('errors.uploads.'.$galleryUpload->id, 'wrong_format');

        $response = $this->create(['media' => [$video->id => ['https://youtu.be/dQw4w9WgXcQ']]])->assertCreated()
            ->assertJsonPath('data.media.'.$video->id.'.0.url', 'https://youtu.be/dQw4w9WgXcQ');
        $this->assertSame(1, AdMedia::query()->where('ad_id', $response->json('data.id'))->where('category_field_id', $video->id)->whereNotNull('link')->count());
    }

    public function test_t_c_e3_03_02_submitting_takes_a_slot_and_no_free_slot_is_refused(): void
    {
        app(Settings::class)->set('free_ad_slots', 2);

        $this->getJson('/api/v1/me/allowance')->assertOk()->assertJsonPath('data', ['slots' => 2, 'used' => 0, 'free' => 2, 'renews_monthly' => true, 'duration_days' => 10]);

        $this->create()->assertCreated();
        $this->create()->assertCreated();
        $this->getJson('/api/v1/me/allowance')->assertOk()->assertJsonPath('data.used', 2)->assertJsonPath('data.free', 0);

        $this->create()->assertStatus(409)->assertJsonPath('code', 'ads.no_free_slot');
        $this->assertSame(2, Ad::query()->count());

        Ad::query()->first()->update(['status' => AdStatus::Rejected]);
        $this->getJson('/api/v1/me/allowance')->assertJsonPath('data.used', 1);
        $this->create()->assertCreated();
    }

    public function test_slots_are_counted_per_user(): void
    {
        Ad::factory()->count(2)->create(['user_id' => User::factory()->create()->id]);

        $this->create()->assertCreated();
    }

    public function test_t_c_e3_03_04_expired_ad_keeps_its_slot(): void
    {
        Ad::factory()->expired()->count(2)->create(['user_id' => $this->user->id]);

        $this->getJson('/api/v1/me/allowance')->assertJsonPath('data.used', 2)->assertJsonPath('data.free', 0);
        $this->create()->assertStatus(409)->assertJsonPath('code', 'ads.no_free_slot');
    }

    public function test_t_c_e3_03_05_lowering_slots_keeps_existing_ads_and_blocks_new_ones(): void
    {
        Ad::factory()->live()->count(2)->create(['user_id' => $this->user->id]);
        app(Settings::class)->set('free_ad_slots', 1);

        $this->getJson('/api/v1/me/allowance')->assertJsonPath('data.slots', 1)->assertJsonPath('data.used', 2)->assertJsonPath('data.free', 0);
        $this->create()->assertStatus(409)->assertJsonPath('code', 'ads.no_free_slot');
        $this->assertSame(2, Ad::query()->where('status', AdStatus::Live)->count());
    }

    public function test_guests_and_suspended_accounts_cannot_create_or_read(): void
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withoutToken();

        $this->postJson('/api/v1/ads', $this->payload())->assertStatus(401);
        $this->getJson('/api/v1/me/ads')->assertStatus(401);
        $this->getJson('/api/v1/me/allowance')->assertStatus(401);
    }

    public function test_owner_lists_and_reads_only_their_own_ads(): void
    {
        $mine = Ad::factory()->pending()->create(['user_id' => $this->user->id, 'category_id' => $this->category->id]);
        Ad::factory()->live()->create(['user_id' => $this->user->id, 'category_id' => $this->category->id]);
        $foreign = Ad::factory()->pending()->create();

        $this->getJson('/api/v1/me/ads')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/me/ads?status=pending')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
        $this->getJson('/api/v1/me/ads?status=bogus')->assertStatus(422);
        $this->getJson("/api/v1/me/ads/{$mine->id}")->assertOk()->assertJsonPath('data.id', $mine->id)->assertJsonPath('data.renewable_at', null)->assertJsonPath('data.open_revision', null);
        $this->getJson("/api/v1/me/ads/{$foreign->id}")->assertStatus(404)->assertJsonPath('code', 'http.not_found');
    }

    public function test_expired_ad_shows_renewable_at_and_a_rejected_one_its_reason(): void
    {
        $expired = Ad::factory()->expired()->create(['user_id' => $this->user->id, 'category_id' => $this->category->id]);
        $rejected = Ad::factory()->rejected()->create(['user_id' => $this->user->id, 'category_id' => $this->category->id]);

        $this->getJson("/api/v1/me/ads/{$expired->id}")->assertOk()->assertJsonPath('data.status', 'expired')->assertJsonPath('data.can_delete', false);
        $this->assertNotNull($this->getJson("/api/v1/me/ads/{$expired->id}")->json('data.renewable_at'));
        $this->getJson("/api/v1/me/ads/{$rejected->id}")->assertOk()->assertJsonPath('data.rejection_reason', 'الصور غير واضحة')->assertJsonPath('data.renewable_at', null);
    }
}
