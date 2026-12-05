<?php

namespace App\Support\Queue;

use App\Support\Mail\FailedJobAlertMail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Rate-limited failed-job alerts: first at once, then at most one summary per
 * 2 hours, none after 4 emails, state forgotten after 1 hour without failures.
 * Workers fail in parallel, so the read-modify-write of the state runs under a cache lock.
 */
class FailedJobAlerter
{
    private const KEY = 'failed-job-alert';

    private const MAX_EMAILS = 4;

    private const SUMMARY_GAP_SECONDS = 7200;

    private const RESET_SECONDS = 3600;

    private const LOCK_SECONDS = 10;

    public function recordFailure(string $jobName, string $message): void
    {
        $recipient = config('queue.failed_alert_email');

        if (! $recipient) {
            Log::warning('Failed job not alerted: ALERT_EMAIL is empty.', ['job' => $jobName]);

            return;
        }

        Cache::lock(self::KEY.':lock', self::LOCK_SECONDS)->block(self::LOCK_SECONDS, function () use ($recipient, $jobName, $message): void {
            /** @var array{sent: int, last_sent_at: int, pending: int} $state */
            $state = Cache::get(self::KEY, ['sent' => 0, 'last_sent_at' => 0, 'pending' => 0]);
            $state['pending']++;

            $due = $state['sent'] === 0
                || ($state['sent'] < self::MAX_EMAILS && now()->timestamp - $state['last_sent_at'] >= self::SUMMARY_GAP_SECONDS);

            if ($due) {
                Mail::to($recipient)->sendNow(new FailedJobAlertMail($jobName, $message, $state['pending']));
                $state = ['sent' => $state['sent'] + 1, 'last_sent_at' => now()->timestamp, 'pending' => 0];
            }

            Cache::put(self::KEY, $state, self::RESET_SECONDS);
        });
    }
}
