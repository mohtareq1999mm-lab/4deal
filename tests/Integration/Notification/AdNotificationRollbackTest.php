<?php

namespace Tests\Integration\Notification;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Ads\Services\SuspensionService;
use RuntimeException;
use Tests\TestCase;

/**
 * TC-E11-02-02: an Ads notification is queued after commit.
 */
class AdNotificationRollbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_t_c_e11_02_02_rolled_back_change_sends_nothing(): void
    {
        $ad = Ad::factory()->live()->create();
        $admin = Admin::factory()->create();

        try {
            DB::transaction(function () use ($admin, $ad): void {
                app(SuspensionService::class)->suspend($admin, $ad->id, 'reason', 'final');

                throw new RuntimeException('rolled back');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(AdStatus::Live, $ad->fresh()->status);
        $this->assertSame(0, DatabaseNotification::query()->count());
        $this->assertCount(0, app('mail.manager')->mailer('array')->getSymfonyTransport()->messages());
    }
}
