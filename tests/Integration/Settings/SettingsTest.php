<?php

namespace Tests\Integration\Settings;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Audit\Models\AuditEntry;
use Modules\Identity\Models\User;
use Modules\Settings\Database\Seeders\LegalDocumentSeeder;
use Modules\Settings\Models\LegalAcceptance;
use Modules\Settings\Models\LegalDocument;
use Modules\Settings\Models\LegalDocumentVersion;
use Modules\Settings\Models\Setting;
use Modules\Settings\Services\SettingsService;
use Modules\Settings\Settings;
use Modules\Settings\SettingsRegistry;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_t_c_e1_06_01_missing_value_returns_default(): void
    {
        $this->assertSame(24, app(Settings::class)->get('top_of_category_hours'));
        $this->assertDatabaseCount('settings', 0);
    }

    public function test_t_c_e1_06_01_every_release_1_setting_is_defined_with_its_rules(): void
    {
        $keys = array_keys(SettingsRegistry::all());

        foreach (['top_of_category_hours', 'default_max_images_per_ad', 'max_image_size_mb', 'default_max_videos_per_ad', 'max_video_size_mb', 'invoice_signature', 'payment_methods', 'support_email', 'support_whatsapp', 'google_sign_in_enabled', 'registrations_enabled', 'free_ad_slots', 'free_ad_duration_days', 'free_allowance_renews_monthly'] as $key) {
            $this->assertContains($key, $keys);
        }

        $hours = SettingsRegistry::find('top_of_category_hours');
        $this->assertSame([1, 720, 'settings.update'], [$hours->min, $hours->max, $hours->permission]);
        $this->assertSame('settings.update_payment_methods', SettingsRegistry::find('payment_methods')->permission);
        $this->assertTrue(SettingsRegistry::find('google_sign_in_enabled')->default);
    }

    public function test_changed_value_is_stored_and_cache_is_cleared_on_write(): void
    {
        $settings = app(Settings::class);
        $this->assertSame(5, $settings->get('max_image_size_mb'));

        $settings->set('max_image_size_mb', 8);

        $this->assertSame(8, $settings->get('max_image_size_mb'));
        $this->assertSame(8, Cache::store('failover')->get(Settings::CACHE_KEY)['max_image_size_mb']);
    }

    public function test_write_clears_the_cached_copy_in_every_failover_store(): void
    {
        try {
            Cache::store('redis')->get('ping');
        } catch (\Throwable) {
            $this->markTestSkipped('Redis is not reachable here (CI has none).');
        }

        foreach (['redis', 'database'] as $store) {
            Cache::store($store)->put(Settings::CACHE_KEY, ['max_image_size_mb' => 1], 600);
        }

        app(Settings::class)->set('max_image_size_mb', 8);

        foreach (['redis', 'database'] as $store) {
            $this->assertNull(Cache::store($store)->get(Settings::CACHE_KEY), "$store kept a stale copy");
        }
    }

    public function test_setting_value_must_have_the_type_of_its_definition(): void
    {
        $admin = Admin::factory()->create();
        $service = app(SettingsService::class);

        foreach ([['max_image_size_mb', '8'], ['google_sign_in_enabled', 'yes'], ['support_email', ['a']], ['support_whatsapp', str_repeat('1', 21)], ['payment_methods', 'x'], ['invoice_signature', 5]] as [$key, $value]) {
            try {
                $service->update($admin, $key, $value);
                $this->fail("$key accepted a value of the wrong type");
            } catch (ApiException $e) {
                $this->assertSame(ErrorCode::ValidationFailed, $e->errorCode, $key);
            }
        }

        $service->update($admin, 'google_sign_in_enabled', false);
        $this->assertFalse(app(Settings::class)->get('google_sign_in_enabled'));
    }

    public function test_changing_a_setting_writes_one_audit_entry_with_old_and_new_value(): void
    {
        $admin = Admin::factory()->create(['name' => 'Boss']);

        app(Settings::class)->set('max_image_size_mb', 8, $admin);

        $entry = AuditEntry::sole();
        $this->assertSame('setting.changed', $entry->event);
        $this->assertSame($admin->id, $entry->actor_id);
        $this->assertSame(5, $entry->properties['old']['القيمة']);
        $this->assertSame(8, $entry->properties['new']['القيمة']);
        $this->assertSame('max_image_size_mb', $entry->properties['new']['المفتاح']);
        $this->assertSame($admin->id, Setting::sole()->updated_by);
    }

    public function test_unknown_key_is_refused(): void
    {
        $this->expectException(ApiException::class);
        app(Settings::class)->set('nope', 1);
    }

    public function test_t_c_e1_06_09_changed_value_seen_by_queued_job_without_restart(): void
    {
        config(['queue.default' => 'database']);
        $settings = app(Settings::class);
        $settings->get('max_video_size_mb'); // the worker process has warmed its cache

        $settings->set('max_video_size_mb', 77);
        ReadVideoLimitJob::dispatch();
        Artisan::call('queue:work', ['connection' => 'database', '--once' => true]);

        $this->assertSame(77, ReadVideoLimitJob::$seen);
        DB::table('jobs')->delete();
    }

    public function test_t_c_e1_06_12_seeder_publishes_locked_version_1_of_terms_and_privacy(): void
    {
        $this->seed(LegalDocumentSeeder::class);

        foreach (['terms', 'privacy'] as $type) {
            $version = LegalDocument::where('type', $type)->firstOrFail()->versions()->firstOrFail();
            $this->assertSame([1, 'published'], [$version->number, $version->status]);
            $this->assertNotNull($version->published_at);
            $this->assertNotEmpty($version->getTranslation('content', 'ar'));
            $this->assertNotEmpty($version->getTranslation('content', 'en'));
        }
    }

    public function test_t_c_e1_06_13_published_version_cannot_be_edited(): void
    {
        $this->seed(LegalDocumentSeeder::class);
        $version = LegalDocumentVersion::firstOrFail();

        try {
            $version->update(['content' => ['ar' => 'x', 'en' => 'y']]);
            $this->fail('edit allowed');
        } catch (ApiException $e) {
            $this->assertSame('legal.version_locked', $e->errorCode->value);
        }
    }

    public function test_acceptance_stores_user_document_version_time_and_language(): void
    {
        $this->seed(LegalDocumentSeeder::class);
        $version = LegalDocumentVersion::firstOrFail();
        $user = User::factory()->create();

        $row = LegalAcceptance::create([
            'user_id' => $user->id,
            'legal_document_id' => $version->legal_document_id,
            'legal_document_version_id' => $version->id,
            'accepted_at' => now(),
            'language' => 'ar',
        ]);

        $this->assertSame('ar', $row->fresh()->language);
        $this->assertDatabaseCount('legal_acceptances', 1);
    }
}
