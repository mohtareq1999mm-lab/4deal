<?php

namespace App\Support\Search;

use App\Support\Mail\SearchAlertMail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * `search:check` (Epic 7 D21, D22): asks the engine if it is healthy and emails ALERT_EMAIL at once, the same way as the
 * failed-job alert: when search goes down, every 30 minutes while it stays down, and once when it is back.
 */
class SearchHealth
{
    private const KEY = 'search-health';

    private const REPEAT_SECONDS = 1800;

    public function isUp(): bool
    {
        try {
            return SearchEngineClient::make()->isHealthy();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Checks the engine once and sends the alert that is due.
     */
    public function check(): bool
    {
        $up = $this->isUp();
        /** @var array{down_since: int, last_alert_at: int}|null $state */
        $state = Cache::get(self::KEY);

        if ($up && $state !== null) {
            $this->send('recovered', 'Search is healthy again.');
            Cache::forget(self::KEY);
        } elseif (! $up && ($state === null || now()->timestamp - $state['last_alert_at'] >= self::REPEAT_SECONDS)) {
            $since = $state['down_since'] ?? now()->timestamp;

            if ($this->send('down', 'The search engine does not answer. Visitors get 503 on search and the category page. Run: docker compose restart meilisearch, then php artisan search:check.')) {
                Cache::forever(self::KEY, ['down_since' => $since, 'last_alert_at' => now()->timestamp]);
            } elseif ($state === null) {
                Cache::forever(self::KEY, ['down_since' => $since, 'last_alert_at' => 0]);
            }
        }

        return $up;
    }

    /**
     * Sends one alert; false when it could not be sent (no recipient or the mailer failed), so the next run tries again.
     *
     * @param  'down'|'recovered'|'test'  $state
     */
    public function send(string $state, string $detail): bool
    {
        $recipient = $this->recipient();

        if ($recipient === null) {
            Log::warning('Search alert not sent: ALERT_EMAIL is empty.', ['state' => $state]);

            return false;
        }

        try {
            Mail::to($recipient)->sendNow(new SearchAlertMail($state, $detail));
        } catch (\Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }

    public function recipient(): ?string
    {
        return config('queue.failed_alert_email') ?: null;
    }
}
