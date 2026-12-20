<?php

namespace Tests\Feature\Search;

use App\Support\Mail\SearchAlertMail;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\Support\UsesSearchEngine;
use Tests\TestCase;

/**
 * Epic 7, E7-01 criterion 7: `search:check` and its email alerts (D21, D22).
 */
class SearchCheckTest extends TestCase
{
    use UsesSearchEngine;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Cache::flush();
        Carbon::setTestNow('2026-12-20 10:00:00');
        config(['queue.failed_alert_email' => 'ops@example.test']);
        $this->bootSearchEngine();
    }

    protected function tearDown(): void
    {
        $this->tearDownSearchEngine();
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_t_c_e7_01_08_search_check_alerts_once_on_down_and_once_on_recovery(): void
    {
        $this->artisan('search:check')->assertSuccessful();
        Mail::assertNothingSent();

        $this->useSearchHost('http://127.0.0.1:1');
        $this->artisan('search:check')->assertFailed();
        Mail::assertSent(SearchAlertMail::class, 1);
        Mail::assertSent(SearchAlertMail::class, fn (SearchAlertMail $mail): bool => $mail->hasTo('ops@example.test') && $mail->state === 'down');

        Carbon::setTestNow(now()->addMinutes(10));
        $this->artisan('search:check')->assertFailed();
        Mail::assertSent(SearchAlertMail::class, 1);

        Carbon::setTestNow(now()->addMinutes(21));
        $this->artisan('search:check')->assertFailed();
        Mail::assertSent(SearchAlertMail::class, 2);

        $this->useSearchHost($this->searchHost);
        $this->artisan('search:check')->assertSuccessful();
        Mail::assertSent(SearchAlertMail::class, 3);
        Mail::assertSent(SearchAlertMail::class, fn (SearchAlertMail $mail): bool => $mail->state === 'recovered');

        $this->artisan('search:check')->assertSuccessful();
        Mail::assertSent(SearchAlertMail::class, 3);
    }

    public function test_t_c_e7_01_09_test_alert_sends_one_email_and_fails_without_alert_email(): void
    {
        $this->artisan('search:check', ['--test-alert' => true])->expectsOutputToContain('ops@example.test')->assertSuccessful();
        Mail::assertSent(SearchAlertMail::class, 1);
        Mail::assertSent(SearchAlertMail::class, fn (SearchAlertMail $mail): bool => $mail->state === 'test');

        config(['queue.failed_alert_email' => null]);
        $this->artisan('search:check', ['--test-alert' => true])->assertFailed();
        Mail::assertSent(SearchAlertMail::class, 1);
    }

    public function test_the_check_is_scheduled_every_minute(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains($event->command, 'search:check'));

        $this->assertNotNull($event);
        $this->assertSame('* * * * *', $event->expression);
    }
}
