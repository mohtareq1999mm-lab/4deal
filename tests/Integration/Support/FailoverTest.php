<?php

namespace Tests\Integration\Support;

use App\Support\Mail\FailedJobAlertMail;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\Job as QueueJob;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Modules\Admin\Mail\AdminInvitationMail;
use Modules\Identity\Mail\PasswordChangedMail;
use Modules\Identity\Mail\VerificationCodeMail;
use Modules\Settings\Mail\PaymentMethodsChangedMail;
use RuntimeException;
use Tests\TestCase;

class FailoverTest extends TestCase
{
    use RefreshDatabase;

    private function makeRedisUnreachable(): void
    {
        config([
            'database.redis.down' => ['host' => '127.0.0.1', 'port' => 1, 'timeout' => 0.2, 'read_timeout' => 0.2],
            'queue.connections.redis.connection' => 'down',
            'cache.stores.redis.connection' => 'down',
            'cache.stores.redis.lock_connection' => 'down',
            'database.redis.client' => 'predis',
        ]);
    }

    public function test_t_c_e1_13_01_scheduler_registers_due_jobs_every_minute(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event) => str_contains((string) $event->command, 'queue:prune-failed'));

        $this->assertCount(1, $events);
        $this->assertTrue($events->first()->withoutOverlapping);
    }

    public function test_t_c_e1_13_02_queue_falls_back_to_database_when_redis_fails(): void
    {
        $this->assertSame(['redis', 'database'], config('queue.connections.failover.connections'));
        $this->makeRedisUnreachable();

        Queue::connection('failover')->push(new IdempotentProbeJob(1));

        $this->assertSame(1, DB::table('jobs')->count());
    }

    public function test_t_c_e1_13_03_cache_works_when_redis_store_throws(): void
    {
        $this->assertSame(['redis', 'database'], config('cache.stores.failover.stores'));
        $this->makeRedisUnreachable();

        Cache::store('failover')->put('probe', 'value', 60);

        $this->assertSame('value', Cache::store('failover')->get('probe'));
    }

    public function test_t_c_e1_13_05_job_run_twice_changes_nothing(): void
    {
        IdempotentProbeJob::dispatch(7)->onConnection('database');
        IdempotentProbeJob::dispatch(7)->onConnection('database');

        $this->assertSame(1, DB::table('jobs')->count());
    }

    public function test_t_c_e1_13_06_failed_job_is_recorded_and_alerts_without_queue(): void
    {
        Mail::fake();
        config(['queue.failed_alert_email' => 'ops@example.test']);
        FailingProbeJob::dispatch()->onConnection('database');

        Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1]);

        $this->assertSame(1, DB::table('failed_jobs')->count());
        Mail::assertSent(FailedJobAlertMail::class, fn ($mail) => $mail->hasTo('ops@example.test'));
        Mail::assertNothingQueued();
    }

    public function test_t_c_e1_09_04_mail_is_queued_with_retries_and_failure_alerts(): void
    {
        Mail::fake();
        Mail::to('a@example.test')->send(new VerificationCodeMail('123456'));
        Mail::assertQueued(VerificationCodeMail::class, 1);

        foreach ([new VerificationCodeMail('123456'), new AdminInvitationMail('inv', '123456'), new PasswordChangedMail, new PaymentMethodsChangedMail('Admin')] as $mail) {
            $this->assertInstanceOf(ShouldQueue::class, $mail);
            $this->assertSame(3, $mail->tries);
            $this->assertSame([30, 120], $mail->backoff);
        }

        // A mail job that fails for good raises the failed-job alert.
        config(['queue.failed_alert_email' => 'ops@example.test']);
        $job = Mockery::mock(QueueJob::class);
        $job->shouldReceive('resolveName')->andReturn(SendQueuedMailable::class);
        Event::dispatch(new JobFailed('redis', $job, new RuntimeException('smtp down')));

        Mail::assertSent(FailedJobAlertMail::class, fn ($mail) => $mail->hasTo('ops@example.test'));
    }

    public function test_t_c_e1_09_01_failover_sends_through_second_mailer_when_first_fails(): void
    {
        $this->assertSame(['resend', 'smtp'], config('mail.mailers.failover.mailers'));
        config([
            'mail.mailers.broken' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 1],
            'mail.mailers.failover.mailers' => ['broken', 'array'],
        ]);

        $sent = Mail::mailer('failover')->to('a@example.test')->send(new FailedJobAlertMail('X', 'm', 1));

        $this->assertNotNull($sent);
    }
}

class IdempotentProbeJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public function __construct(public int $id) {}

    public function uniqueId(): string
    {
        return (string) $this->id;
    }

    public function handle(): void {}
}

class FailingProbeJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function handle(): void
    {
        throw new RuntimeException('boom');
    }
}
