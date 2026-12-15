<?php

namespace Tests\Integration\Ads;

use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Modules\Ads\Events\AdPurged;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdContactEvent;
use Modules\Ads\Models\AdFieldValue;
use Modules\Ads\Models\AdMedia;
use Modules\Ads\Models\AdRevision;
use Modules\Ads\Models\MediaUpload;
use Modules\Catalog\Models\CategoryField;
use Tests\TestCase;

/**
 * TC-E3-05-08 and TC-E3-05-09: `ads:purge` removes an ad one month after it was deleted.
 */
class PurgeAdsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00:00', 'UTC'));
    }

    private function storedUpload(Ad $ad, ?AdRevision $revision = null): MediaUpload
    {
        $upload = MediaUpload::factory()->create(['ad_id' => $revision === null ? $ad->id : null, 'ad_revision_id' => $revision?->id, 'attached_at' => now()->subMonths(2)]);
        Storage::disk('media')->put($upload->path, 'bytes');

        return $upload;
    }

    public function test_t_c_e3_05_08_purge_removes_ad_rows_and_files_after_one_month(): void
    {
        $ad = Ad::factory()->create();
        $revision = AdRevision::factory()->create(['ad_id' => $ad->id, 'category_id' => $ad->category_id]);
        $upload = $this->storedUpload($ad);
        $revisionUpload = $this->storedUpload($ad, $revision);
        AdMedia::create(['ad_id' => $ad->id, 'media_upload_id' => $upload->id, 'kind' => 'image', 'path' => $upload->path, 'position' => 0]);
        AdFieldValue::create(['ad_id' => $ad->id, 'category_field_id' => CategoryField::factory()->create()->id, 'value_text' => 'x']);
        AdContactEvent::create(['ad_id' => $ad->id, 'user_id' => $ad->user_id, 'type' => 'reveal']);
        $ad->forceFill(['deleted_at' => now()->subMonth()->subDay()])->save();

        $this->artisan('ads:purge')->assertSuccessful();

        $this->assertDatabaseMissing('ads', ['id' => $ad->id]);
        $this->assertDatabaseMissing('ad_media', ['ad_id' => $ad->id]);
        $this->assertDatabaseMissing('ad_field_values', ['ad_id' => $ad->id]);
        $this->assertDatabaseMissing('ad_revisions', ['ad_id' => $ad->id]);
        $this->assertDatabaseMissing('ad_contact_events', ['ad_id' => $ad->id]);
        $this->assertModelMissing($upload);
        $this->assertModelMissing($revisionUpload);
        $this->assertFalse(Storage::disk('media')->exists($upload->path));
        $this->assertFalse(Storage::disk('media')->exists($revisionUpload->path));
    }

    public function test_purge_keeps_recent_deletes_and_live_ads(): void
    {
        $recent = Ad::factory()->create();
        $recent->forceFill(['deleted_at' => now()->subMonth()->addDay()])->save();
        $live = Ad::factory()->live()->create();
        $file = $this->storedUpload($recent);

        $this->artisan('ads:purge')->assertSuccessful();

        $this->assertDatabaseHas('ads', ['id' => $recent->id]);
        $this->assertDatabaseHas('ads', ['id' => $live->id]);
        $this->assertTrue(Storage::disk('media')->exists($file->path));
    }

    public function test_purge_never_deletes_a_file_another_ad_still_uses(): void
    {
        $gone = Ad::factory()->create();
        $keeper = Ad::factory()->live()->create();
        $upload = $this->storedUpload($gone);
        AdMedia::create(['ad_id' => $gone->id, 'media_upload_id' => $upload->id, 'kind' => 'image', 'path' => $upload->path, 'position' => 0]);
        AdMedia::create(['ad_id' => $keeper->id, 'media_upload_id' => $upload->id, 'kind' => 'image', 'path' => $upload->path, 'position' => 0]);
        $gone->forceFill(['deleted_at' => now()->subMonths(2)])->save();

        $this->artisan('ads:purge')->assertSuccessful();

        $this->assertDatabaseMissing('ads', ['id' => $gone->id]);
        $this->assertTrue(Storage::disk('media')->exists($upload->path));
    }

    public function test_t_c_e3_05_09_purge_fires_ad_purged_after_commit(): void
    {
        $ad = Ad::factory()->create();
        $ad->forceFill(['deleted_at' => now()->subMonths(2)])->save();
        $rowWasGone = null;
        Event::listen(AdPurged::class, function (AdPurged $event) use (&$rowWasGone): void {
            $rowWasGone = Ad::withTrashed()->whereKey($event->adId)->doesntExist();
        });

        $this->artisan('ads:purge')->assertSuccessful();

        $this->assertTrue($rowWasGone);
    }

    public function test_the_command_is_scheduled_daily(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'ads:purge'));

        $this->assertNotNull($event);
        $this->assertSame('0 0 * * *', $event->expression);
        $this->assertTrue($event->onOneServer);
    }
}
