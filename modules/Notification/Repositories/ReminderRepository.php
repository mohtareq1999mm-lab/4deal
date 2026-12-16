<?php

namespace Modules\Notification\Repositories;

use Carbon\CarbonInterface;

interface ReminderRepository
{
    /**
     * Claim the (subject, milestone) key for one send. True only for the caller whose claim won: the key is new,
     * or an earlier claim never delivered and is older than $leaseSeconds. A delivered key is never claimed again.
     */
    public function claim(string $subjectType, string $subjectId, string $milestone, string $notificationId, CarbonInterface $now, int $leaseSeconds): bool;

    public function release(string $subjectType, string $subjectId, string $milestone): void;

    /**
     * Mark the claim made for this notification as delivered. Unknown ids are ignored.
     */
    public function markSent(string $notificationId, CarbonInterface $sentAt): void;
}
