<?php

namespace Tests\Feature\Settings;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Modules\Admin\Models\Admin;
use Modules\Audit\Models\AuditEntry;
use Modules\Identity\Mail\VerificationCodeMail;
use Modules\Settings\Database\Seeders\LegalDocumentSeeder;
use Modules\Settings\Models\LegalAcceptance;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaticPagesTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = '/api/v1/admin/pages';

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
        $this->seed(LegalDocumentSeeder::class);
    }

    private function actingAsAdmin(Admin $admin): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($admin));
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

    private function publishedPage(string $key, string $ar, ?string $en = null): void
    {
        $admin = $this->adminWith(['pages.edit', 'pages.publish']);
        $this->actingAsAdmin($admin)->putJson(self::ADMIN."/$key/draft", ['content' => ['ar' => $ar, 'en' => $en]])->assertOk();
        $this->actingAsAdmin($admin)->postJson(self::ADMIN."/$key/publish")->assertOk();
    }

    public function test_t_c_e8_07_01_admin_saves_a_draft_and_publishes_a_page(): void
    {
        $admin = $this->adminWith(['pages.edit', 'pages.publish']);

        $this->actingAsAdmin($admin)->postJson(self::ADMIN.'/about/publish')->assertUnprocessable()->assertJsonPath('code', 'validation.failed');
        $this->actingAsAdmin($admin)->putJson(self::ADMIN.'/about/draft', ['content' => ['en' => 'Only English']])
            ->assertUnprocessable()->assertJsonPath('code', 'validation.arabic_required');

        $this->actingAsAdmin($admin)->putJson(self::ADMIN.'/about/draft', ['content' => ['ar' => 'نبذة عنا', 'en' => 'About us']])
            ->assertOk()->assertJsonPath('data.draft.en', 'About us')->assertJsonPath('data.published', null);
        $this->actingAsAdmin($admin)->postJson(self::ADMIN.'/about/publish')
            ->assertOk()->assertJsonPath('data.published.ar', 'نبذة عنا');

        $this->actingAsAdmin($admin)->putJson(self::ADMIN.'/about/draft', ['content' => ['ar' => 'نص عربي فقط']])->assertOk()
            ->assertJsonPath('data.draft.en', null)->assertJsonPath('data.published.en', 'About us');
        $this->actingAsAdmin($admin)->getJson(self::ADMIN.'/about')->assertOk()->assertJsonPath('data.draft.ar', 'نص عربي فقط');
    }

    public function test_t_c_e8_07_02_unknown_page_key_is_404(): void
    {
        $admin = $this->adminWith(['pages.edit', 'pages.publish']);

        $this->getJson('/api/v1/pages/pricing')->assertNotFound();
        $this->getJson('/api/v1/pages/terms')->assertNotFound();
        $this->actingAsAdmin($admin)->getJson(self::ADMIN.'/pricing')->assertNotFound();
        $this->actingAsAdmin($admin)->putJson(self::ADMIN.'/pricing/draft', ['content' => ['ar' => 'نص']])->assertNotFound();
        $this->actingAsAdmin($admin)->postJson(self::ADMIN.'/pricing/publish')->assertNotFound();
        $this->assertDatabaseCount('static_pages', 3);
    }

    public function test_t_c_e8_07_03_draft_and_publish_need_their_permissions(): void
    {
        $editor = $this->adminWith(['pages.edit']);
        $publisher = $this->adminWith(['pages.publish']);
        $nobody = $this->adminWith(['settings.view']);
        $draft = ['content' => ['ar' => 'نص']];

        $this->putJson(self::ADMIN.'/faq/draft', $draft)->assertUnauthorized();
        $this->actingAsAdmin($nobody)->getJson(self::ADMIN)->assertForbidden();
        $this->actingAsAdmin($nobody)->putJson(self::ADMIN.'/faq/draft', $draft)->assertForbidden();
        $this->actingAsAdmin($publisher)->putJson(self::ADMIN.'/faq/draft', $draft)->assertForbidden();
        $this->actingAsAdmin($editor)->putJson(self::ADMIN.'/faq/draft', $draft)->assertOk();
        $this->actingAsAdmin($editor)->postJson(self::ADMIN.'/faq/publish')->assertForbidden();
        $this->actingAsAdmin($publisher)->postJson(self::ADMIN.'/faq/publish')->assertOk();
        $this->actingAsAdmin($editor)->getJson(self::ADMIN.'/faq')->assertOk();
    }

    public function test_t_c_e8_07_04_scripts_raw_html_and_unsafe_links_are_removed(): void
    {
        $this->publishedPage('contact', "# اتصل بنا\n\n<script>alert(1)</script>\n\n<img src=x onerror=alert(2)>\n\n[click](javascript:alert(3)) و [safe](https://example.com)");

        $page = $this->getJson('/api/v1/pages/contact')->assertOk()->json('data');

        $this->assertStringContainsString('<h1>اتصل بنا</h1>', $page['html']);
        $this->assertStringContainsString('href="https://example.com"', $page['html']);
        foreach (['<script', 'alert(1)', 'onerror', '<img', 'javascript:'] as $bad) {
            $this->assertStringNotContainsString($bad, str_replace('alert(2)', '', $page['html']));
        }
        $this->assertStringContainsString('# اتصل بنا', $page['markdown']);
    }

    public function test_t_c_e8_07_05_public_page_shows_the_published_copy_only(): void
    {
        $admin = $this->adminWith(['pages.edit', 'pages.publish']);

        $this->getJson('/api/v1/pages/faq')->assertNotFound();
        $this->actingAsAdmin($admin)->putJson(self::ADMIN.'/faq/draft', ['content' => ['ar' => 'مسودة']])->assertOk();
        $this->getJson('/api/v1/pages/faq')->assertNotFound();

        $this->publishedPage('faq', 'الأسئلة', 'Questions');
        $this->actingAsAdmin($admin)->putJson(self::ADMIN.'/faq/draft', ['content' => ['ar' => 'مسودة جديدة']])->assertOk();

        $this->getJson('/api/v1/pages/faq', ['Accept-Language' => 'en'])->assertOk()
            ->assertJsonPath('data.key', 'faq')->assertJsonPath('data.markdown', 'Questions');
        $this->getJson('/api/v1/pages/faq', ['Accept-Language' => 'ar'])->assertJsonPath('data.markdown', 'الأسئلة');

        $this->publishedPage('about', 'عربي فقط');
        $this->getJson('/api/v1/pages/about', ['Accept-Language' => 'en'])->assertJsonPath('data.markdown', 'عربي فقط');
    }

    public function test_t_c_e8_07_06_admin_page_list_shows_all_five(): void
    {
        $this->publishedPage('about', 'نبذة');
        $admin = $this->adminWith(['pages.edit']);

        $pages = $this->actingAsAdmin($admin)->getJson(self::ADMIN)->assertOk()->json('data.pages');

        $this->assertSame(['about', 'contact', 'faq', 'terms', 'privacy'], array_column($pages, 'key'));
        $this->assertSame(['page', 'page', 'page', 'legal', 'legal'], array_column($pages, 'kind'));
        $this->assertSame([true, false, false, true, true], array_column($pages, 'is_published'));
        $this->assertSame(1, $pages[3]['version']);
    }

    public function test_t_c_e8_07_07_new_terms_version_is_recorded_for_new_acceptances(): void
    {
        Mail::fake();
        Http::fake(['*' => Http::response(['success' => true])]);
        $editor = $this->adminWith(['legal.edit', 'legal.publish']);
        $this->actingAsAdmin($editor)->putJson('/api/v1/admin/legal-documents/terms/draft', ['content' => ['ar' => 'شروط جديدة']])->assertOk();
        $this->actingAsAdmin($editor)->postJson('/api/v1/admin/legal-documents/terms/publish')->assertOk();
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        $this->withToken('')->postJson('/api/v1/auth/register', [
            'email' => 'sara@example.com', 'mobile' => '01012345678', 'password' => 'kT7#vq91zLm',
            'accepted_terms' => true, 'captcha_token' => 'turnstile-token',
        ])->assertCreated();
        $code = Mail::queued(VerificationCodeMail::class)->last()->code;
        $this->postJson('/api/v1/auth/verify-email', ['email' => 'sara@example.com', 'code' => $code])->assertOk();

        $versions = LegalAcceptance::query()->join('legal_document_versions as v', 'v.id', '=', 'legal_document_version_id')
            ->join('legal_documents as d', 'd.id', '=', 'v.legal_document_id')->pluck('v.number', 'd.type');
        $this->assertSame(2, $versions['terms']);
        $this->assertSame(1, $versions['privacy']);
    }

    public function test_t_c_e8_07_10_publish_is_audited(): void
    {
        $this->publishedPage('about', 'نبذة', 'About');
        $this->publishedPage('about', 'نبذة جديدة');

        $this->assertTrue(AuditEntry::where('event', 'page.published')->whereNotNull('actor_id')->exists());

        $draft = AuditEntry::where('event', 'page.draft_saved')->orderByDesc('id')->firstOrFail()->properties;
        $this->assertSame(['ar' => 'نبذة', 'en' => 'About'], $draft['old']['draft']);
        $this->assertSame(['ar' => 'نبذة', 'en' => 'About'], $draft['old']['published']);
        $this->assertSame(['ar' => 'نبذة جديدة'], $draft['new']['draft']);

        $published = AuditEntry::where('event', 'page.published')->orderByDesc('id')->firstOrFail()->properties;
        $this->assertSame(['ar' => 'نبذة', 'en' => 'About'], $published['old']['published']);
        $this->assertSame(['ar' => 'نبذة جديدة'], $published['new']['published'], 'old and new copies, both languages, are in the entry');
    }
}
