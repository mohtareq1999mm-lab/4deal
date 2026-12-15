<?php

namespace Tests\Integration\Ads;

use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdMedia;
use Modules\Ads\Models\AdRevision;
use Modules\Ads\Models\MediaUpload;
use Tests\TestCase;

/**
 * TC-E3-01-13 and the D39 guard: `ads:clean-media` never deletes a file the live ad or an open revision uses.
 */
class CleanMediaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function upload(array $attributes = []): MediaUpload
    {
        $upload = MediaUpload::factory()->create($attributes);
        Storage::disk('media')->put($upload->path, 'bytes');

        return $upload;
    }

    private function clean(): void
    {
        $this->artisan('ads:clean-media')->assertSuccessful();
    }

    public function test_t_c_e3_01_13_cleanup_deletes_unattached_uploads_after_24_hours(): void
    {
        $old = $this->upload(['created_at' => now()->subHours(25)]);
        $fresh = $this->upload(['created_at' => now()->subHours(23)]);

        $this->clean();

        $this->assertModelMissing($old);
        $this->assertFalse(Storage::disk('media')->exists($old->path));
        $this->assertModelExists($fresh);
        $this->assertTrue(Storage::disk('media')->exists($fresh->path));
    }

    public function test_files_of_rejected_cancelled_or_superseded_revisions_go_after_7_days_and_open_ones_stay(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00'));
        $gone = [];

        foreach (['rejected', 'cancelled', 'superseded'] as $status) {
            $revision = AdRevision::factory()->create(['status' => $status, 'decided_at' => now()->subDays(8)]);
            $gone[] = $this->upload(['ad_id' => null, 'ad_revision_id' => $revision->id, 'attached_at' => now()->subDays(9)]);
        }

        $recent = AdRevision::factory()->create(['status' => 'rejected', 'decided_at' => now()->subDays(6)]);
        $open = AdRevision::factory()->create(['status' => 'open']);
        $recentFile = $this->upload(['ad_revision_id' => $recent->id, 'attached_at' => now()->subDays(9)]);
        $openFile = $this->upload(['ad_revision_id' => $open->id, 'attached_at' => now()->subDays(30), 'created_at' => now()->subDays(30)]);

        $this->clean();

        foreach ($gone as $upload) {
            $this->assertModelMissing($upload);
            $this->assertFalse(Storage::disk('media')->exists($upload->path));
        }

        $this->assertTrue(Storage::disk('media')->exists($recentFile->path), 'a rejected revision keeps its files 7 days');
        $this->assertTrue(Storage::disk('media')->exists($openFile->path), 'an open revision keeps its files');
    }

    public function test_a_live_ads_file_survives_every_cleanup_path(): void
    {
        $ad = Ad::factory()->live()->create();
        $old = now()->subDays(40);
        $stale = ['created_at' => $old, 'attached_at' => null, 'ad_id' => null];
        $rejected = AdRevision::factory()->create(['ad_id' => $ad->id, 'status' => 'rejected', 'decided_at' => $old]);

        $paths = [
            'unattached by the row but used by ad_media' => $this->upload($stale),
            'in a rejected revision but used by ad_media' => $this->upload([...$stale, 'ad_revision_id' => $rejected->id, 'attached_at' => $old]),
            'attached to the live ad' => $this->upload([...$stale, 'ad_id' => $ad->id, 'attached_at' => $old]),
        ];

        foreach ([0, 1] as $position => $index) {
            AdMedia::create(['ad_id' => $ad->id, 'media_upload_id' => array_values($paths)[$index]->id, 'kind' => 'image', 'path' => array_values($paths)[$index]->path, 'position' => $position]);
        }

        $this->clean();

        foreach ($paths as $case => $upload) {
            $this->assertModelExists($upload);
            $this->assertTrue(Storage::disk('media')->exists($upload->path), "File $case was deleted.");
        }
    }

    public function test_the_command_is_scheduled_daily(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'ads:clean-media'));

        $this->assertNotNull($event);
        $this->assertSame('0 0 * * *', $event->expression);
        $this->assertTrue($event->onOneServer);
    }
}
