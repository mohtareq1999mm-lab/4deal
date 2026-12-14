<?php

namespace Tests\Integration\Ads;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdMedia;
use Modules\Ads\Models\AdRevision;
use Modules\Ads\Models\MediaUpload;
use Tests\TestCase;

/**
 * TC-E3-04-11 and TC-E3-04-14: the reference check keeps files of a live ad or an open revision, and the files of a
 * rejected revision go after 7 days.
 */
class RevisionMediaCleanupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
    }

    private function storedUpload(array $attributes = []): MediaUpload
    {
        $upload = MediaUpload::factory()->create($attributes + ['created_at' => now()->subDays(40)]);
        Storage::disk('media')->put($upload->path, 'x');

        return $upload;
    }

    public function test_t_c_e3_04_11_file_used_by_live_ad_or_open_revision_survives_every_cleanup(): void
    {
        $ad = Ad::factory()->live()->create();
        $live = $this->storedUpload(['ad_id' => $ad->id, 'attached_at' => now()->subDays(40)]);
        AdMedia::query()->create(['ad_id' => $ad->id, 'media_upload_id' => $live->id, 'kind' => 'image', 'path' => $live->path, 'position' => 0]);
        $revision = AdRevision::factory()->create(['ad_id' => $ad->id, 'category_id' => $ad->category_id, 'submitted_at' => now()->subDays(40)]);
        $proposed = $this->storedUpload(['ad_revision_id' => $revision->id, 'attached_at' => now()->subDays(40)]);

        $this->travel(60)->days();
        $this->artisan('ads:clean-media')->assertSuccessful();

        Storage::disk('media')->assertExists($live->path);
        Storage::disk('media')->assertExists($proposed->path);
    }

    public function test_t_c_e3_04_14_rejected_revision_files_are_deleted_after_7_days(): void
    {
        $ad = Ad::factory()->live()->create();
        $revision = AdRevision::factory()->create(['ad_id' => $ad->id, 'category_id' => $ad->category_id, 'status' => 'rejected', 'decided_at' => now()]);
        $proposed = $this->storedUpload(['ad_revision_id' => $revision->id, 'attached_at' => now()]);

        $this->travel(6)->days();
        $this->artisan('ads:clean-media')->assertSuccessful();
        Storage::disk('media')->assertExists($proposed->path);

        $this->travel(2)->days();
        $this->artisan('ads:clean-media')->assertSuccessful();
        Storage::disk('media')->assertMissing($proposed->path);
    }
}
