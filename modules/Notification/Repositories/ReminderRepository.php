<?php

namespace Modules\Notification\Repositories;

use Carbon\CarbonInterface;

interface ReminderRepository
{
    /**
     * Insert the (subject, milestone) key. True only for the caller whose insert won;
     * a duplicate key (repeat or parallel run) is ignored and answers false.
     */
    public function claim(string $subjectType, string $subjectId, string $milestone, CarbonInterface $sentAt): bool;

    public function release(string $subjectType, string $subjectId, string $milestone): void;
}
