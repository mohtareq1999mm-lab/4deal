<?php

namespace Modules\Notification\Repositories;

use Carbon\CarbonInterface;
use Modules\Notification\Models\NotificationReminder;

class EloquentReminderRepository implements ReminderRepository
{
    public function claim(string $subjectType, string $subjectId, string $milestone, string $notificationId, CarbonInterface $now, int $leaseSeconds): bool
    {
        $inserted = NotificationReminder::query()->insertOrIgnore([
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'milestone' => $milestone,
            'claimed_at' => $now->utc(),
            'notification_id' => $notificationId,
        ]) === 1;

        if ($inserted) {
            return true;
        }

        // One conditional UPDATE: of parallel callers only one can match the stale, undelivered row.
        return NotificationReminder::query()
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->where('milestone', $milestone)
            ->whereNull('sent_at')
            ->where('claimed_at', '<=', $now->utc()->subSeconds($leaseSeconds))
            ->update(['claimed_at' => $now->utc(), 'notification_id' => $notificationId]) === 1;
    }

    public function release(string $subjectType, string $subjectId, string $milestone): void
    {
        NotificationReminder::query()
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->where('milestone', $milestone)
            ->delete();
    }

    public function markSent(string $notificationId, CarbonInterface $sentAt): void
    {
        NotificationReminder::query()
            ->where('notification_id', $notificationId)
            ->whereNull('sent_at')
            ->update(['sent_at' => $sentAt->utc()]);
    }
}
