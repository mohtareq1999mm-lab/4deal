<?php

namespace Tests\Integration\Notification;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Queue;
use Modules\Identity\Models\User;
use Modules\Notification\Models\NotificationReminder;
use Modules\Notification\Notifications\TestNotification;
use Modules\Notification\Services\ReminderService;
use Tests\TestCase;

/**
 * TC-E11-04-01 to 04: a reminder is sent once per subject and milestone.
 */
class ReminderServiceTest extends TestCase
{
    use RefreshDatabase;

    private function send(User $user, string $milestone = 'ends_in_7_days'): bool
    {
        return app(ReminderService::class)->sendOnce($user, $milestone, new TestNotification($milestone));
    }

    public function test_t_c_e11_04_01_reminder_is_sent_once_per_subject_and_milestone(): void
    {
        $user = User::factory()->create();

        $this->assertTrue($this->send($user, 'ends_in_7_days'));
        $this->assertTrue($this->send($user, 'ends_in_1_day'));
        $this->assertFalse($this->send($user, 'ends_in_7_days'));

        $this->assertSame(2, $user->notifications()->count());
        $this->assertSame(2, NotificationReminder::count());
        $this->assertNotNull(NotificationReminder::first()->sent_at);
    }

    public function test_t_c_e11_04_02_second_and_parallel_runs_send_nothing(): void
    {
        $user = User::factory()->create();
        $this->assertTrue($this->send($user));

        // A parallel run lost the insert race: the key row already exists, so nothing is sent.
        $this->assertFalse($this->send($user));
        $this->assertFalse($this->send($user));

        $this->assertSame(1, $user->notifications()->count());
    }

    public function test_t_c_e11_04_03_run_across_cairo_midnight_sends_once(): void
    {
        $user = User::factory()->create();

        $this->travelTo('2026-12-15 21:59:50'); // 23:59:50 in Cairo
        $this->assertTrue($this->send($user));

        $this->travelTo('2026-12-15 22:00:10'); // 00:00:10 on the next Cairo day
        $this->assertFalse($this->send($user));

        $this->assertSame(1, $user->notifications()->count());
    }

    public function test_t_c_e11_04_04_run_after_a_missed_day_sends_once(): void
    {
        $user = User::factory()->create();

        $this->travelTo('2026-12-17 10:00:00'); // the job did not run on the 16th
        $this->assertTrue($this->send($user));

        $this->travelTo('2026-12-18 10:00:00');
        $this->assertFalse($this->send($user));

        $this->assertSame(1, $user->notifications()->count());
    }

    public function test_failed_send_releases_the_claim_so_a_retry_can_send(): void
    {
        $user = User::factory()->create();
        $broken = new class extends TestNotification
        {
            public function __construct()
            {
                parent::__construct('x');
            }

            public function via(object $notifiable): array
            {
                throw new \RuntimeException('channel down');
            }
        };

        try {
            app(ReminderService::class)->sendOnce($user, 'ends_in_7_days', $broken);
            $this->fail('expected exception');
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, NotificationReminder::count());
        $this->assertTrue($this->send($user));
    }

    private function queuedNotification(): TestNotification
    {
        return new QueuedTestNotification('queued');
    }

    public function test_queued_send_that_never_delivers_is_retried_after_the_lease_and_not_before(): void
    {
        $user = User::factory()->create();
        Queue::fake();

        $this->assertTrue(app(ReminderService::class)->sendOnce($user, 'm', $this->queuedNotification()));
        // Two calls at once, or a second call while the job may still run: one send.
        $this->assertFalse(app(ReminderService::class)->sendOnce($user, 'm', $this->queuedNotification()));
        Queue::assertPushed(SendQueuedNotifications::class, 1);
        $this->assertNull(NotificationReminder::first()->sent_at);

        // The job failed for good and nothing was delivered: the reminder is not lost.
        $this->travelTo(now()->addHours(3));
        $this->assertTrue(app(ReminderService::class)->sendOnce($user, 'm', $this->queuedNotification()));
        Queue::assertPushed(SendQueuedNotifications::class, 2);
        $this->assertSame(1, NotificationReminder::count());
    }

    public function test_delivered_queued_send_is_never_repeated(): void
    {
        $user = User::factory()->create();

        $this->assertTrue(app(ReminderService::class)->sendOnce($user, 'm', $this->queuedNotification()));
        $this->assertNotNull(NotificationReminder::first()->sent_at);

        $this->travelTo(now()->addDays(2));
        $this->assertFalse(app(ReminderService::class)->sendOnce($user, 'm', $this->queuedNotification()));
        $this->assertSame(1, $user->notifications()->count());
    }
}

class QueuedTestNotification extends TestNotification implements ShouldQueue
{
    use Queueable;
}
