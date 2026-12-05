<?php

namespace Tests\Unit\Support;

use App\Support\Mail\FailedJobAlertMail;
use App\Support\Queue\FailedJobAlerter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\TestCase;

class FailedJobAlerterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Cache::flush();
        Carbon::setTestNow('2026-12-05 10:00:00');
        config(['queue.failed_alert_email' => 'ops@example.test']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function recordFailure(): void
    {
        app(FailedJobAlerter::class)->recordFailure('App\Jobs\Boom', 'it broke');
    }

    private function failEveryHalfHourFor(int $hours): void
    {
        for ($i = 0; $i < $hours * 2; $i++) {
            $this->recordFailure();
            Carbon::setTestNow(now()->addMinutes(30));
        }
    }

    public function test_t_c_e1_13_07_first_failure_alerts_at_once(): void
    {
        $this->recordFailure();

        Mail::assertSentCount(1);
        Mail::assertSent(FailedJobAlertMail::class, fn ($mail) => $mail->hasTo('ops@example.test'));
    }

    public function test_empty_alert_email_logs_a_warning_and_sends_nothing(): void
    {
        config(['queue.failed_alert_email' => null]);
        Log::shouldReceive('warning')->once()->with(Mockery::pattern('/ALERT_EMAIL/'), Mockery::type('array'));

        $this->recordFailure();

        Mail::assertNothingSent();
    }

    public function test_the_state_lock_is_released_after_each_failure(): void
    {
        $this->recordFailure();
        $this->recordFailure();

        $lock = Cache::lock('failed-job-alert:lock', 10);
        $this->assertTrue($lock->get());
        $lock->release();
    }

    public function test_t_c_e1_13_08_summary_at_most_every_2_hours(): void
    {
        $this->failEveryHalfHourFor(2);
        Mail::assertSentCount(1);

        $this->recordFailure();
        Mail::assertSentCount(2);
        Mail::assertSent(FailedJobAlertMail::class, fn ($mail) => $mail->failureCount === 4);
    }

    public function test_t_c_e1_13_09_alerts_stop_after_4_emails(): void
    {
        $this->failEveryHalfHourFor(12);

        Mail::assertSentCount(4);
    }

    public function test_t_c_e1_13_10_counter_resets_after_1_hour_without_failures(): void
    {
        $this->failEveryHalfHourFor(12);
        Mail::assertSentCount(4);

        Carbon::setTestNow(now()->addMinutes(61));
        $this->recordFailure();

        Mail::assertSentCount(5);
    }
}
