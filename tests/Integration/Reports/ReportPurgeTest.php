<?php

namespace Tests\Integration\Reports;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Models\Admin;
use Modules\Ads\Models\Ad;
use Modules\Audit\Models\AuditEntry;
use Modules\Reports\Models\Report;
use Modules\Reports\Services\ReportHandlingService;
use Tests\TestCase;

/**
 * TC-E9-05-07: `ads:purge` removes the purged ad's reports and keeps their audit entries (Epic 9 D11).
 */
class ReportPurgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_t_c_e9_05_07_purge_removes_the_ads_reports_and_keeps_their_audit(): void
    {
        Storage::fake('media');
        $ad = Ad::factory()->live()->create();
        $handled = Report::factory()->create(['ad_id' => $ad->id]);
        $open = Report::factory()->create(['ad_id' => $ad->id]);
        $other = Report::factory()->create();
        app(ReportHandlingService::class)->dismiss(Admin::factory()->create(), $handled->id, 'لا مخالفة في الإعلان');
        $ad->forceFill(['deleted_at' => now()->subMonths(2)])->save();

        $this->artisan('ads:purge')->assertSuccessful();

        $this->assertDatabaseMissing('reports', ['id' => $handled->id]);
        $this->assertDatabaseMissing('reports', ['id' => $open->id]);
        $this->assertDatabaseHas('reports', ['id' => $other->id]);
        $entry = AuditEntry::query()->where('event', 'report.dismissed')->where('subject_id', $handled->id)->sole();
        $this->assertSame('لا مخالفة في الإعلان', $entry->reason);
    }
}
