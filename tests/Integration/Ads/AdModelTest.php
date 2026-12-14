<?php

namespace Tests\Integration\Ads;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdRevision;
use Tests\TestCase;

class AdModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_ads_table_exists(): void
    {
        foreach (['ads', 'ad_field_values', 'ad_media', 'ad_revisions', 'media_uploads', 'ad_contact_events', 'ad_move_batches'] as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
    }

    public function test_the_factory_has_a_state_for_every_status(): void
    {
        foreach (AdStatus::cases() as $status) {
            $ad = Ad::factory()->{$status->value}()->create();

            $this->assertSame($status, $ad->fresh()->status);
        }

        $this->assertNull(Ad::factory()->pending()->create()->published_at);
        $live = Ad::factory()->live()->create();
        $this->assertTrue($live->published_at->isPast());
        $this->assertTrue($live->expires_at->isFuture());
        $this->assertTrue(Ad::factory()->expired()->create()->expires_at->isPast());
        $this->assertNotNull(Ad::factory()->rejected()->create()->rejection_reason);
        $suspended = Ad::factory()->suspended()->create();
        $this->assertSame([AdStatus::Live, 'correction'], [$suspended->status_before_suspension, $suspended->suspension_mode]);
    }

    public function test_a_deleted_ad_is_soft_deleted_and_keeps_its_revisions(): void
    {
        $ad = Ad::factory()->live()->create();
        $revision = AdRevision::factory()->for($ad)->create();

        $ad->delete();

        $this->assertSoftDeleted('ads', ['id' => $ad->id]);
        $this->assertSame($ad->id, $revision->fresh()->ad_id);
        $this->assertSame('open', $revision->fresh()->status);
    }
}
