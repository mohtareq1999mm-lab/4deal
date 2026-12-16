<?php

namespace Modules\Ads\Notifications;

use Illuminate\Mail\Mailable;
use Modules\Ads\Mail\AdMoveSummaryMail;
use Modules\Notification\Notifications\AccountNotification;

/**
 * A batch move moved `$count` ads of the owner: one summary per owner, not one per ad.
 */
class AdMoveSummaryNotification extends AccountNotification
{
    /**
     * @param  array<string, string>  $categoryNames  Target category name by locale.
     */
    public function __construct(public int $count, public array $categoryNames)
    {
        parent::__construct();
    }

    protected function event(): string
    {
        return 'ad_move_summary';
    }

    protected function mailable(string $locale): Mailable
    {
        return new AdMoveSummaryMail($this->count, $this->localized($this->categoryNames, $locale), $locale);
    }

    protected function params(): array
    {
        return ['count' => $this->count, 'category' => $this->categoryNames];
    }
}
