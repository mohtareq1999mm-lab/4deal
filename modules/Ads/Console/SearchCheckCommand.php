<?php

namespace Modules\Ads\Console;

use App\Support\Search\SearchHealth;
use Illuminate\Console\Command;

class SearchCheckCommand extends Command
{
    protected $signature = 'search:check {--test-alert : Send a test alert email to ALERT_EMAIL and exit}';

    protected $description = 'Check the search engine once and email ALERT_EMAIL when it goes down, every 30 minutes while down, and when it is back';

    public function handle(SearchHealth $health): int
    {
        if ($this->option('test-alert')) {
            $recipient = $health->recipient();

            if ($recipient === null || ! $health->send('test', 'This is a test of the search alert. If you read it, alerts reach you.')) {
                $this->error('ALERT_EMAIL is empty or the test mail could not be sent.');

                return self::FAILURE;
            }

            $this->info("Test alert sent to {$recipient}.");

            return self::SUCCESS;
        }

        if ($health->check()) {
            $this->info('Search is up.');

            return self::SUCCESS;
        }

        $this->error('Search is down.');

        return self::FAILURE;
    }
}
