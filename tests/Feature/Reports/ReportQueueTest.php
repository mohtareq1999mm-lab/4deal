<?php

namespace Tests\Feature\Reports;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\Admin\Models\Admin;
use Modules\Ads\Models\Ad;
use Modules\Ads\Notifications\AdSuspendedNotification;
use Modules\Audit\Models\AuditEntry;
use Modules\Identity\Models\User;
use Modules\Reports\Models\Report;
use Modules\Reports\Models\ReportReason;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * TC-E9-05-01 to 06, 08: the Admin report queue, dismiss and suspend from a report (Epic 9 D18, D19, D20).
 */
class ReportQueueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsAdminWith(array $permissions): Admin
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions($permissions);
        $admin = Admin::factory()->create()->assignRole($role);

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withToken(JWTAuth::fromUser($admin));

        return $admin;
    }

    private function handler(): Admin
    {
        return $this->actingAsAdminWith(['reports.handle']);
    }

    public function test_t_c_e9_05_01_queue_shows_ad_reason_note_and_reporter(): void
    {
        $reporter = User::factory()->create(['name' => 'منى علي']);
        $reason = ReportReason::factory()->create(['name' => ['ar' => 'احتيال', 'en' => 'Fraud']]);
        $report = Report::factory()->create(['user_id' => $reporter->id, 'report_reason_id' => $reason->id, 'note' => 'السعر غير حقيقي']);
        $ad = Ad::query()->findOrFail($report->ad_id);
        $this->handler();

        $this->getJson('/api/v1/admin/reports')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $report->id)
            ->assertJsonPath('data.0.ad', ['id' => $ad->id, 'title' => $ad->title, 'status' => 'live', 'deleted' => false])
            ->assertJsonPath('data.0.reason', ['id' => $reason->id, 'name' => ['ar' => 'احتيال', 'en' => 'Fraud']])
            ->assertJsonPath('data.0.note', 'السعر غير حقيقي')
            ->assertJsonPath('data.0.reporter', ['id' => $reporter->id, 'name' => 'منى علي'])
            ->assertJsonPath('data.0.status', 'open')
            ->assertJsonPath('data.0.outcome', null)
            ->assertJsonPath('data.0.handled_by', null)
            ->assertJsonPath('data.0.admin_note', null)
            ->assertJsonPath('data.0.handled_at', null)
            ->assertJsonPath('data.0.created_at', $report->created_at->toIso8601String());
    }

    public function test_t_c_e9_05_02_queue_is_open_first_oldest_first_and_filters(): void
    {
        $fraud = ReportReason::factory()->create();
        $spam = ReportReason::factory()->create();
        $ad = Ad::factory()->live()->create();
        $handled = Report::factory()->create(['created_at' => now()->subDays(5), 'status' => 'handled', 'outcome' => 'dismissed', 'handled_at' => now()->subDays(4)]);
        $newOpen = Report::factory()->create(['ad_id' => $ad->id, 'report_reason_id' => $fraud->id, 'created_at' => now()->subDay()]);
        $oldOpen = Report::factory()->create(['report_reason_id' => $spam->id, 'created_at' => now()->subDays(3)]);
        $this->handler();

        $this->getJson('/api/v1/admin/reports')->assertOk()->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.*.id', [$oldOpen->id, $newOpen->id, $handled->id]);
        $this->getJson('/api/v1/admin/reports?per_page=2&page=2')->assertOk()->assertJsonPath('data.*.id', [$handled->id]);

        $this->getJson('/api/v1/admin/reports?status=open')->assertOk()->assertJsonPath('data.*.id', [$oldOpen->id, $newOpen->id]);
        $this->getJson('/api/v1/admin/reports?status=handled')->assertOk()->assertJsonPath('data.*.id', [$handled->id]);
        $this->getJson("/api/v1/admin/reports?reason_id={$spam->id}")->assertOk()->assertJsonPath('data.*.id', [$oldOpen->id]);
        $this->getJson("/api/v1/admin/reports?ad_id={$ad->id}")->assertOk()->assertJsonPath('data.*.id', [$newOpen->id]);
        $this->getJson('/api/v1/admin/reports?status=closed')->assertUnprocessable()->assertJsonPath('code', 'validation.failed');
    }

    public function test_t_c_e9_05_03_dismiss_with_a_note_is_audited(): void
    {
        Notification::fake();
        $report = Report::factory()->create();
        $silent = Report::factory()->create();
        $admin = $this->handler();

        $this->postJson("/api/v1/admin/reports/{$report->id}/dismiss", ['note' => 'لا مخالفة في الإعلان'])
            ->assertOk()
            ->assertJsonPath('data.id', $report->id)
            ->assertJsonPath('data.status', 'handled')
            ->assertJsonPath('data.outcome', 'dismissed')
            ->assertJsonPath('data.handled_by', ['id' => $admin->id, 'name' => $admin->name])
            ->assertJsonPath('data.admin_note', 'لا مخالفة في الإعلان');
        $this->postJson("/api/v1/admin/reports/{$silent->id}/dismiss")->assertOk()->assertJsonPath('data.admin_note', null);
        $this->assertNotNull(Report::query()->findOrFail($report->id)->handled_at);

        $entry = AuditEntry::query()->where('event', 'report.dismissed')->where('subject_id', $report->id)->sole();
        $this->assertSame($admin->id, (int) $entry->actor_id);
        $this->assertSame('لا مخالفة في الإعلان', $entry->reason);
        $this->assertEquals(['old' => ['الحالة' => 'open'], 'new' => ['الحالة' => 'handled', 'النتيجة' => 'dismissed']], $entry->properties->all());
        $this->assertSame(2, AuditEntry::query()->where('event', 'report.dismissed')->count());

        // A handled report is not handled again; the note has a limit; the ad is untouched and the reporter not told.
        $this->postJson("/api/v1/admin/reports/{$report->id}/dismiss")->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
        $this->postJson('/api/v1/admin/reports/'.Report::factory()->create()->id.'/dismiss', ['note' => str_repeat('ب', 1001)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('note', 'errors');
        $this->postJson('/api/v1/admin/reports/999999/dismiss')->assertNotFound();
        $this->assertSame(2, AuditEntry::query()->where('event', 'report.dismissed')->count());
        $this->assertSame('live', Ad::query()->findOrFail($report->ad_id)->status->value);
        Notification::assertNothingSent();
    }

    public function test_t_c_e9_05_04_suspending_from_a_report_suspends_the_ad_and_closes_all_open_reports_with_audit(): void
    {
        Notification::fake();
        $ad = Ad::factory()->live()->create();
        [$first, $second, $third] = Report::factory()->count(3)->create(['ad_id' => $ad->id])->all();
        $done = Report::factory()->create(['ad_id' => $ad->id, 'status' => 'handled', 'outcome' => 'dismissed', 'handled_at' => now()->subDay()]);
        $elsewhere = Report::factory()->create();
        $admin = $this->actingAsAdminWith(['reports.handle', 'ads.suspend']);

        $this->postJson("/api/v1/admin/reports/{$second->id}/suspend-ad", ['reason' => 'محتوى مخالف لسياسة النشر', 'mode' => 'final'])
            ->assertOk()
            ->assertJsonPath('data.id', $second->id)
            ->assertJsonPath('data.status', 'handled')
            ->assertJsonPath('data.outcome', 'ad_suspended')
            ->assertJsonPath('data.handled_by.id', $admin->id)
            ->assertJsonPath('data.ad.status', 'suspended');

        // The ad went through the Epic 3 suspension: status, mode, reason, its audit entry and the owner's message.
        $suspended = Ad::query()->findOrFail($ad->id);
        $this->assertSame('suspended', $suspended->status->value);
        $this->assertSame('final', $suspended->suspension_mode);
        $this->assertSame('محتوى مخالف لسياسة النشر', $suspended->suspension_reason);
        $this->assertSame(1, AuditEntry::query()->where('event', 'ad.suspended')->where('subject_id', $ad->id)->count());
        Notification::assertSentTo($suspended->user()->firstOrFail(), AdSuspendedNotification::class);
        Notification::assertCount(1);

        // Every open report of the ad is closed, one audit entry each; other reports are untouched.
        foreach ([$first, $second, $third] as $report) {
            $fresh = Report::query()->findOrFail($report->id);
            $this->assertSame(['handled', 'ad_suspended', $admin->id], [$fresh->status->value, $fresh->outcome?->value, $fresh->handled_by_admin_id]);
            $entry = AuditEntry::query()->where('event', 'report.ad_suspended')->where('subject_id', $report->id)->sole();
            $this->assertSame($admin->id, (int) $entry->actor_id);
            $this->assertSame('محتوى مخالف لسياسة النشر', $entry->reason);
            $this->assertEquals(['old' => ['الحالة' => 'open'], 'new' => ['الحالة' => 'handled', 'النتيجة' => 'ad_suspended']], $entry->properties->all());
        }
        $this->assertSame(3, AuditEntry::query()->where('event', 'report.ad_suspended')->count());
        $this->assertSame('dismissed', Report::query()->findOrFail($done->id)->outcome?->value);
        $this->assertSame('open', Report::query()->findOrFail($elsewhere->id)->status->value);

        // A handled report cannot suspend again; an ad that cannot be suspended leaves the report open; reason and mode are required.
        $this->postJson("/api/v1/admin/reports/{$first->id}/suspend-ad", ['reason' => 'مرة أخرى', 'mode' => 'final'])->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
        $onSuspendedAd = Report::factory()->create(['ad_id' => Ad::factory()->suspended()->create()->id]);
        $this->postJson("/api/v1/admin/reports/{$onSuspendedAd->id}/suspend-ad", ['reason' => 'مرة أخرى', 'mode' => 'final'])->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
        $this->assertSame('open', Report::query()->findOrFail($onSuspendedAd->id)->status->value);
        $this->postJson("/api/v1/admin/reports/{$elsewhere->id}/suspend-ad", ['mode' => 'later'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason', 'mode'], 'errors');
        $this->assertSame(3, AuditEntry::query()->where('event', 'report.ad_suspended')->count());
        Notification::assertCount(1);
    }

    public function test_t_c_e9_05_05_suspend_needs_ads_suspend_and_dismiss_does_not(): void
    {
        $report = Report::factory()->create();
        $this->handler();

        $this->postJson("/api/v1/admin/reports/{$report->id}/suspend-ad", ['reason' => 'محتوى مخالف', 'mode' => 'final'])
            ->assertForbidden()
            ->assertJsonPath('code', 'auth.forbidden');
        $this->assertSame('live', Ad::query()->findOrFail($report->ad_id)->status->value);
        $this->assertSame('open', Report::query()->findOrFail($report->id)->status->value);

        $this->postJson("/api/v1/admin/reports/{$report->id}/dismiss")->assertOk()->assertJsonPath('data.outcome', 'dismissed');
        $this->assertSame(0, AuditEntry::query()->where('event', 'ad.suspended')->count());
    }

    public function test_t_c_e9_05_06_open_reports_of_a_deleted_ad_stay_in_the_queue(): void
    {
        $report = Report::factory()->create();
        Ad::query()->findOrFail($report->ad_id)->delete();
        $this->actingAsAdminWith(['reports.handle', 'ads.suspend']);

        $this->getJson('/api/v1/admin/reports?status=open')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$report->id])
            ->assertJsonPath('data.0.ad.id', $report->ad_id)
            ->assertJsonPath('data.0.ad.deleted', true);

        // A deleted ad cannot be suspended; the Admin dismisses its reports.
        $this->postJson("/api/v1/admin/reports/{$report->id}/suspend-ad", ['reason' => 'محتوى مخالف', 'mode' => 'final'])->assertNotFound();
        $this->assertSame('open', Report::query()->findOrFail($report->id)->status->value);

        $this->postJson("/api/v1/admin/reports/{$report->id}/dismiss", ['note' => 'الإعلان محذوف'])
            ->assertOk()
            ->assertJsonPath('data.outcome', 'dismissed')
            ->assertJsonPath('data.ad.deleted', true);
        $this->getJson('/api/v1/admin/reports?status=open')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_d26_a_direct_suspend_closes_every_open_report_of_the_ad(): void
    {
        $ad = Ad::factory()->live()->create();
        [$first, $second] = Report::factory()->count(2)->create(['ad_id' => $ad->id])->all();
        $done = Report::factory()->create(['ad_id' => $ad->id, 'status' => 'handled', 'outcome' => 'dismissed', 'handled_at' => now()->subDay()]);
        $elsewhere = Report::factory()->create();
        $admin = $this->actingAsAdminWith(['ads.suspend']);

        $this->postJson("/api/v1/admin/ads/{$ad->id}/suspend", ['reason' => 'محتوى مخالف لسياسة النشر', 'mode' => 'correction'])->assertOk();

        foreach ([$first, $second] as $report) {
            $fresh = Report::query()->findOrFail($report->id);
            $this->assertSame(['handled', 'ad_suspended', $admin->id, null], [$fresh->status->value, $fresh->outcome?->value, $fresh->handled_by_admin_id, $fresh->admin_note]);
            $this->assertNotNull($fresh->handled_at);
            $entry = AuditEntry::query()->where('event', 'report.ad_suspended')->where('subject_id', $report->id)->sole();
            $this->assertSame($admin->id, (int) $entry->actor_id);
            $this->assertSame('محتوى مخالف لسياسة النشر', $entry->reason);
            $this->assertEquals(['old' => ['الحالة' => 'open'], 'new' => ['الحالة' => 'handled', 'النتيجة' => 'ad_suspended']], $entry->properties->all());
        }
        $this->assertSame(2, AuditEntry::query()->where('event', 'report.ad_suspended')->count());
        $this->assertSame('dismissed', Report::query()->findOrFail($done->id)->outcome?->value);
        $this->assertSame('open', Report::query()->findOrFail($elsewhere->id)->status->value);
    }

    public function test_t_c_e9_05_08_queue_needs_reports_handle(): void
    {
        $report = Report::factory()->create();

        $this->getJson('/api/v1/admin/reports')->assertStatus(401);

        $this->actingAsAdminWith(['ads.suspend', 'reviews.moderate']);
        $this->getJson('/api/v1/admin/reports')->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
        $this->postJson("/api/v1/admin/reports/{$report->id}/dismiss")->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
        $this->postJson("/api/v1/admin/reports/{$report->id}/suspend-ad", ['reason' => 'محتوى مخالف', 'mode' => 'final'])
            ->assertForbidden()
            ->assertJsonPath('code', 'auth.forbidden');

        $this->assertSame('open', Report::query()->findOrFail($report->id)->status->value);
        $this->assertSame('live', Ad::query()->findOrFail($report->ad_id)->status->value);
    }
}
