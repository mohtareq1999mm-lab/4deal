<?php

namespace Tests\Feature\Settings;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Admin\Models\Admin;
use Modules\Ads\Models\MediaUpload;
use Modules\Audit\Models\AuditEntry;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryService;
use Modules\Catalog\Services\CategoryTree;
use Modules\Settings\Services\HomePageService;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Epic 8, E8-03 the home page built from sections: the Admin's CRUD and order, the public `GET /api/v1/home`, its
 * cache, and the safe Markdown of text blocks.
 */
class HomeSectionsTest extends TestCase
{
    use RefreshDatabase;

    private const SECTIONS = '/api/v1/admin/home/sections';

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
        Storage::fake('media');
        app(CategoryTree::class)->forget();
    }

    private function admin(string ...$permissions): static
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions($permissions);
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser(Admin::factory()->create()->assignRole($role)));
    }

    private function editor(): static
    {
        return $this->admin('home.edit');
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function text(string $ar = 'مرحبا بكم', ?string $en = 'Welcome', array $extra = []): TestResponse
    {
        return $this->postJson(self::SECTIONS, ['type' => 'text', 'content' => ['ar' => $ar, 'en' => $en]] + $extra);
    }

    private function uploadedBanner(): int
    {
        $canvas = imagecreatetruecolor(8, 8);
        ob_start();
        imagepng($canvas);
        $bytes = (string) ob_get_clean();

        $id = $this->postJson('/api/v1/admin/home/banner-uploads', ['size' => strlen($bytes), 'mime' => 'image/png'])->assertOk()->json('data.upload_id');
        Storage::disk('media')->put(MediaUpload::query()->findOrFail($id)->path, $bytes);

        return $id;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function home(string $language = 'ar'): array
    {
        return $this->withHeader('Accept-Language', $language)->getJson('/api/v1/home')->assertOk()->json('data.sections');
    }

    /**
     * Section ids on the home page at a UTC time; the cache is cleared first because it keeps real time.
     *
     * @return list<int>
     */
    private function idsAt(string $utc): array
    {
        app(HomePageService::class)->forget();

        return $this->travelTo($utc, fn () => collect($this->home())->pluck('id')->all());
    }

    public function test_t_c_e8_03_01_admin_creates_each_section_type(): void
    {
        $this->editor();
        $main = Category::factory()->create();
        $other = Category::factory()->create();
        $upload = $this->uploadedBanner();

        $banner = $this->postJson(self::SECTIONS, ['type' => 'banner', 'upload_id' => $upload, 'link' => 'https://example.com/sale', 'content' => ['ar' => 'عرض', 'en' => 'Sale']])
            ->assertCreated()->assertJsonPath('data.type', 'banner')->assertJsonPath('data.link', 'https://example.com/sale')->assertJsonPath('data.content.en', 'Sale');
        $this->assertNotNull(MediaUpload::query()->findOrFail($upload)->attached_at, 'the banner file is attached, so the 24-hour cleanup keeps it');

        $this->postJson(self::SECTIONS, ['type' => 'categories', 'category_ids' => [$other->id, $main->id]])
            ->assertCreated()->assertJsonPath('data.category_ids', [$other->id, $main->id]);
        $this->postJson(self::SECTIONS, ['type' => 'ads_slider', 'content' => ['ar' => 'إعلانات مميزة']])->assertCreated()->assertJsonPath('data.type', 'ads_slider');
        $this->text()->assertCreated()->assertJsonPath('data.type', 'text');

        $this->getJson(self::SECTIONS)->assertOk()->assertJsonPath('data.sections.0.id', $banner->json('data.id'))->assertJsonCount(4, 'data.sections');
        $this->postJson(self::SECTIONS, ['type' => 'carousel'])->assertStatus(422);
        $this->postJson(self::SECTIONS, ['type' => 'categories', 'category_ids' => []])->assertStatus(422);
        $this->postJson(self::SECTIONS, ['type' => 'banner', 'content' => ['ar' => 'عرض']])->assertStatus(422);

        $sub = Category::factory()->childOf($main)->create();
        $this->postJson(self::SECTIONS, ['type' => 'categories', 'category_ids' => [$sub->id]])->assertStatus(422);

        $id = $this->text('نص قديم')->json('data.id');
        $this->putJson(self::SECTIONS."/$id", ['content' => ['ar' => 'نص جديد'], 'is_hidden' => true])->assertOk()->assertJsonPath('data.content.ar', 'نص جديد')->assertJsonPath('data.is_hidden', true);
        $this->deleteJson(self::SECTIONS."/$id")->assertOk()->assertJsonPath('data', null)->assertJsonPath('message', __('messages.home_section_deleted'));
        $this->putJson(self::SECTIONS."/$id", ['content' => ['ar' => 'نص']])->assertNotFound();

        $order = collect($this->getJson(self::SECTIONS)->json('data.sections'))->pluck('id')->reverse()->values()->all();
        $this->putJson(self::SECTIONS.'/order', ['order' => $order])->assertOk()->assertJsonPath('data.sections.0.id', $order[0]);
        $this->putJson(self::SECTIONS.'/order', ['order' => array_slice($order, 1)])->assertStatus(409);
    }

    public function test_t_c_e8_03_02_second_paid_ads_slider_section_is_refused(): void
    {
        $this->editor();
        $first = $this->postJson(self::SECTIONS, ['type' => 'ads_slider', 'content' => ['ar' => 'إعلانات مميزة']])->assertCreated()->json('data.id');

        $this->postJson(self::SECTIONS, ['type' => 'ads_slider', 'content' => ['ar' => 'إعلانات أخرى']])->assertStatus(422)->assertJsonPath('code', 'validation.failed')->assertJsonStructure(['errors' => ['type']]);

        $this->deleteJson(self::SECTIONS."/$first")->assertOk()->assertJsonPath('data', null)->assertJsonPath('message', __('messages.home_section_deleted'));
        $this->postJson(self::SECTIONS, ['type' => 'ads_slider', 'content' => ['ar' => 'إعلانات أخرى']])->assertCreated();
    }

    public function test_t_c_e8_03_03_sections_need_home_edit(): void
    {
        $this->getJson(self::SECTIONS)->assertStatus(401);

        $this->admin('settings.view');
        $this->getJson(self::SECTIONS)->assertForbidden();
        $this->text()->assertForbidden();
        $this->putJson(self::SECTIONS.'/1', ['content' => ['ar' => 'نص']])->assertForbidden();
        $this->deleteJson(self::SECTIONS.'/1')->assertForbidden();
        $this->putJson(self::SECTIONS.'/order', ['order' => []])->assertForbidden();
        $this->postJson('/api/v1/admin/home/banner-uploads', ['size' => 1000, 'mime' => 'image/png'])->assertForbidden();

        $this->editor();
        $this->getJson(self::SECTIONS)->assertOk();
    }

    public function test_t_c_e8_03_04_home_shows_sections_in_order_inside_their_period(): void
    {
        $this->editor();
        $main = Category::factory()->create();
        $first = $this->postJson(self::SECTIONS, ['type' => 'categories', 'category_ids' => [$main->id]])->json('data.id');
        $second = $this->text('الثاني')->json('data.id');
        $third = $this->text('الثالث', null, ['starts_at' => '2026-12-20T10:00', 'ends_at' => '2026-12-20T12:00'])->assertCreated()->json('data.id');

        $this->assertSame([$first, $second], $this->idsAt('2026-12-20 07:30:00'));
        // 10:00 to 12:00 Cairo time (UTC+2 in winter) is 08:00 to 10:00 UTC.
        $this->assertSame([$first, $second, $third], $this->idsAt('2026-12-20 08:30:00'));
        $this->assertSame([$first, $second], $this->idsAt('2026-12-20 10:00:00'), 'the end hour is not shown');

        $this->putJson(self::SECTIONS.'/order', ['order' => [$third, $second, $first]])->assertOk();
        $this->travelTo('2026-12-20 08:30:00', function () use ($first, $second, $third, $main): void {
            app(HomePageService::class)->forget();
            $home = $this->home();
            $this->assertSame([$third, $second, $first], collect($home)->pluck('id')->all());
            $this->assertSame(['text', 'text', 'categories'], collect($home)->pluck('type')->all());
            $this->assertSame($main->id, $home[2]['categories'][0]['id']);
        });

        $this->putJson(self::SECTIONS."/$third", ['starts_at' => '2026-12-20T10:30'])->assertStatus(422);
        $this->putJson(self::SECTIONS."/$third", ['starts_at' => '2026-12-20T12:00', 'ends_at' => '2026-12-20T11:00'])->assertStatus(422);
    }

    public function test_t_c_e8_03_05_hidden_or_out_of_period_sections_are_not_shown(): void
    {
        $this->editor();
        $shown = $this->text('ظاهر')->json('data.id');
        $this->text('مخفي', null, ['is_hidden' => true]);
        $this->text('لم يبدأ', null, ['starts_at' => '2026-12-21T10:00']);
        $this->text('انتهى', null, ['starts_at' => '2026-12-19T10:00', 'ends_at' => '2026-12-20T10:00']);

        $this->assertSame([$shown], $this->idsAt('2026-12-20 12:00:00'));
    }

    public function test_t_c_e8_03_06_arabic_required_english_falls_back(): void
    {
        $this->editor();

        $this->text('Hello only English', 'Hello')->assertStatus(422)->assertJsonPath('code', 'validation.arabic_required');
        $this->postJson(self::SECTIONS, ['type' => 'text'])->assertStatus(422);

        $withEnglish = $this->text('مرحبا', 'Hello')->assertCreated()->json('data.id');
        $arabicOnly = $this->text('أهلا', null)->assertCreated()->json('data.id');

        $byId = fn (string $language): array => collect($this->home($language))->keyBy('id')->all();
        $this->assertSame('Hello', $byId('en')[$withEnglish]['markdown']);
        $this->assertSame('أهلا', $byId('en')[$arabicOnly]['markdown'], 'English falls back to Arabic');
        $this->assertSame('مرحبا', $byId('ar')[$withEnglish]['markdown']);
    }

    public function test_t_c_e8_03_07_change_clears_the_home_cache(): void
    {
        $this->editor();
        $id = $this->text('الأول')->json('data.id');

        $this->assertSame('الأول', $this->home()[0]['markdown']);

        $this->putJson(self::SECTIONS."/$id", ['content' => ['ar' => 'الثاني']])->assertOk();
        $this->assertSame('الثاني', $this->home()[0]['markdown'], 'an edit shows at once');

        $other = $this->text('آخر')->json('data.id');
        $this->assertCount(2, $this->home(), 'a new section shows at once');

        $this->putJson(self::SECTIONS."/$other", ['is_hidden' => true])->assertOk();
        $this->assertCount(1, $this->home(), 'hiding shows at once');

        $this->putJson(self::SECTIONS.'/order', ['order' => [$other, $id]])->assertOk();
        $this->deleteJson(self::SECTIONS."/$id")->assertOk()->assertJsonPath('data', null)->assertJsonPath('message', __('messages.home_section_deleted'));
        $this->assertCount(0, $this->home(), 'a delete shows at once');

        // Not an Admin change: written straight to the table, it shows only after the cache is cleared or expires.
        $this->putJson(self::SECTIONS."/$other", ['is_hidden' => false])->assertOk();
        $this->assertCount(1, $this->home());
        DB::table('home_sections')->where('id', $other)->update(['is_hidden' => true]);
        $this->assertCount(1, $this->home(), 'the cached copy is served');
        $this->assertSame(300, HomePageService::CACHE_SECONDS, 'the copy expires after 5 minutes');
        app(HomePageService::class)->forget();
        $this->assertCount(0, $this->home());
    }

    public function test_t_c_e8_03_08_text_block_markdown_is_rendered_safe(): void
    {
        $this->editor();
        $markdown = "# عنوان\n\n**غامق** و [رابط](https://example.com)\n\n<script>alert(1)</script>\n\n<div onclick=\"x()\">خام</div>\n\n[سيئ](javascript:alert(1)) و ![صورة](javascript:alert(2))\n\n[بيانات](data:text/html;base64,PHNjcmlwdD4=)";
        $this->text($markdown)->assertCreated();

        $section = $this->home()[0];
        $this->assertSame($markdown, $section['markdown']);
        $this->assertStringContainsString('<h1>عنوان</h1>', $section['html']);
        $this->assertStringContainsString('<strong>غامق</strong>', $section['html']);
        $this->assertStringContainsString('<a href="https://example.com">رابط</a>', $section['html']);
        $this->assertStringNotContainsStringIgnoringCase('<script', $section['html']);
        $this->assertStringNotContainsStringIgnoringCase('<div', $section['html']);
        $this->assertStringNotContainsString('onclick', $section['html']);
        $this->assertStringNotContainsStringIgnoringCase('javascript:', $section['html']);
        $this->assertStringNotContainsStringIgnoringCase('data:text', $section['html']);

    }

    public function test_t_c_e8_03_09_section_changes_are_audited(): void
    {
        $this->editor();
        $id = $this->text()->json('data.id');
        $second = $this->text('آخر')->json('data.id');
        $this->putJson(self::SECTIONS."/$id", ['is_hidden' => true]);
        $this->putJson(self::SECTIONS.'/order', ['order' => [$second, $id]]);
        $this->deleteJson(self::SECTIONS."/$id");

        $events = AuditEntry::query()->where('event', 'like', 'home.%')->orderBy('id')->pluck('event')->all();
        $this->assertSame(['home.section_created', 'home.section_created', 'home.section_updated', 'home.sections_reordered', 'home.section_deleted'], $events);

        $updated = AuditEntry::query()->where('event', 'home.section_updated')->firstOrFail();
        $this->assertSame('admin', $updated->actor_type);
        $this->assertNotNull($updated->actor_id);
    }

    public function test_t_c_e8_03_10_hiding_showing_renaming_or_removing_a_category_clears_the_home_cache(): void
    {
        $admin = Admin::factory()->create();
        $categories = app(CategoryService::class);
        $main = Category::factory()->create();
        $this->editor()->postJson(self::SECTIONS, ['type' => 'categories', 'category_ids' => [$main->id]])->assertCreated();
        $names = fn (): array => array_column($this->home()[0]['categories'], 'name');

        $this->assertCount(1, $names());

        $categories->hide($admin, $main, true);
        $this->assertSame([], $names(), 'a hidden category leaves the section at once');

        $categories->show($admin, $main);
        $this->assertCount(1, $names(), 'a shown category returns at once');

        $categories->rename($admin, $main, ['ar' => 'اسم جديد']);
        $this->assertSame(['اسم جديد'], $names());

        $categories->remove($admin, $main);
        $this->assertSame([], $names(), 'a removed category leaves the section at once');
    }
}
