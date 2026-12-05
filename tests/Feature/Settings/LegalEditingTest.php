<?php

namespace Tests\Feature\Settings;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Admin;
use Modules\Audit\Models\AuditEntry;
use Modules\Settings\Database\Seeders\LegalDocumentSeeder;
use Modules\Settings\Models\LegalDocument;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LegalEditingTest extends TestCase
{
    use RefreshDatabase;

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

    /**
     * @return array{content: array{ar: string, en: string}}
     */
    private function text(string $suffix): array
    {
        return ['content' => ['ar' => "نص $suffix", 'en' => "Text $suffix"]];
    }

    public function test_t_c_e1_06_12_publish_creates_locked_version(): void
    {
        $editor = $this->adminWith(['legal.edit']);
        $publisher = $this->adminWith(['legal.publish']);

        $this->actingAsAdmin($editor)->putJson('/api/v1/admin/legal-documents/terms/draft', $this->text('v2'))
            ->assertOk()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.number', 2);
        $this->actingAsAdmin($editor)->postJson('/api/v1/admin/legal-documents/terms/publish')->assertForbidden();

        $this->getJson('/api/v1/legal-documents/terms')->assertJsonPath('data.number', 1);

        $this->actingAsAdmin($publisher)->postJson('/api/v1/admin/legal-documents/terms/publish')
            ->assertOk()->assertJsonPath('data.status', 'published')->assertJsonPath('data.number', 2);

        $this->getJson('/api/v1/legal-documents/terms')
            ->assertOk()->assertJsonPath('data.number', 2)->assertJsonPath('data.content.en', 'Text v2');
    }

    public function test_t_c_e1_07_03_arabic_required_english_optional(): void
    {
        $editor = $this->adminWith(['legal.edit']);
        $url = '/api/v1/admin/legal-documents/terms/draft';

        foreach ([['en' => 'Only English'], ['ar' => '', 'en' => 'Only English'], ['ar' => 'English letters only']] as $content) {
            $this->actingAsAdmin($editor)->putJson($url, ['content' => $content])
                ->assertUnprocessable()->assertJsonPath('code', 'validation.arabic_required');
        }

        $this->actingAsAdmin($editor)->putJson($url, ['content' => ['ar' => 'نص عربي فقط']])->assertOk()
            ->assertJsonPath('data.content.ar', 'نص عربي فقط');
        $this->actingAsAdmin($editor)->putJson($url, ['content' => ['ar' => 'نص عربي', 'en' => null]])->assertOk();
    }

    public function test_t_c_e1_06_13_published_version_cannot_be_edited(): void
    {
        $editor = $this->adminWith(['legal.edit']);
        $publisher = $this->adminWith(['legal.publish']);
        $this->actingAsAdmin($editor)->putJson('/api/v1/admin/legal-documents/privacy/draft', $this->text('a'))->assertOk();
        $this->actingAsAdmin($publisher)->postJson('/api/v1/admin/legal-documents/privacy/publish')->assertOk();

        $this->actingAsAdmin($editor)->putJson('/api/v1/admin/legal-documents/privacy/draft', $this->text('b'))
            ->assertOk()->assertJsonPath('data.number', 3);

        $published = LegalDocument::where('type', 'privacy')->first()->versions()->where('number', 2)->first();
        $this->assertSame('Text a', $published->getTranslation('content', 'en'));
        $this->assertSame('published', $published->status);

        $this->actingAsAdmin($publisher)->postJson('/api/v1/admin/legal-documents/privacy/publish')->assertOk();
        $this->actingAsAdmin($publisher)->postJson('/api/v1/admin/legal-documents/privacy/publish')
            ->assertStatus(422)->assertJsonPath('code', 'validation.failed');
    }

    public function test_t_c_e1_06_14_publishing_is_audited(): void
    {
        $editor = $this->adminWith(['legal.edit']);
        $publisher = $this->adminWith(['legal.publish']);
        $this->actingAsAdmin($editor)->putJson('/api/v1/admin/legal-documents/terms/draft', $this->text('x'))->assertOk();
        $this->actingAsAdmin($publisher)->postJson('/api/v1/admin/legal-documents/terms/publish')->assertOk();

        $this->assertTrue(AuditEntry::where('event', 'legal.published')->where('actor_id', $publisher->id)->exists());
        $this->assertTrue(AuditEntry::where('event', 'legal.draft_saved')->where('actor_id', $editor->id)->exists());
    }

    public function test_draft_needs_arabic_and_admin_can_read_document(): void
    {
        $viewer = $this->adminWith(['settings.view', 'legal.edit']);

        $this->actingAsAdmin($viewer)->putJson('/api/v1/admin/legal-documents/terms/draft', ['content' => ['en' => 'only']])
            ->assertStatus(422)->assertJsonPath('code', 'validation.arabic_required');
        $this->actingAsAdmin($viewer)->putJson('/api/v1/admin/legal-documents/nope/draft', $this->text('x'))->assertNotFound();

        $this->actingAsAdmin($viewer)->putJson('/api/v1/admin/legal-documents/terms/draft', $this->text('d'))->assertOk();
        $this->actingAsAdmin($viewer)->getJson('/api/v1/admin/legal-documents/terms')
            ->assertOk()->assertJsonPath('data.published.number', 1)->assertJsonPath('data.draft.content.ar', 'نص d');
    }
}
