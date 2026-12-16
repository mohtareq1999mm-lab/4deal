<?php

namespace Modules\Notification\Repositories;

use Carbon\CarbonInterface;
use Modules\Notification\Models\NotificationReminder;

class EloquentReminderRepository implements ReminderRepository
{
    public function claim(string $subjectType, string $subjectId, string $milestone, CarbonInterface $sentAt): bool
    {
        return NotificationReminder::query()->insertOrIgnore([
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'milestone' => $milestone,
            'sent_at' => $sentAt->utc(),
        ]) === 1;
    }

    public function release(string $subjectType, string $subjectId, string $milestone): void
    {
        NotificationReminder::query()
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->where('milestone', $milestone)
            ->delete();
    }
}
