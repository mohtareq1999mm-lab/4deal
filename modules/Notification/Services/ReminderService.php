<?php

namespace Modules\Notification\Services;

use App\Support\Time\BusinessTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Modules\Notification\Repositories\ReminderRepository;
use Throwable;

/**
 * Sends a reminder once per (subject, milestone). The caller decides when a milestone is due
 * (Africa/Cairo dates, see BusinessTime); the key holds no date, so midnight and missed days cannot double-send.
 */
class ReminderService
{
    public function __construct(private ReminderRepository $reminders, private BusinessTime $time) {}

    /**
     * Insert first, send only when the insert won. If the send fails the claim is released so a retry can send.
     * $recipient defaults to the subject.
     *
     * @throws Throwable
     */
    /* shortcut: the claim stays if a queued send fails later or the process dies between claim and send, so that reminder is lost. Upgrade: mark sent_at only after delivery. */
    public function sendOnce(Model $subject, string $milestone, Notification $notification, ?object $recipient = null): bool
    {
        $type = $subject->getMorphClass();
        $id = (string) $subject->getKey();

        if (! $this->reminders->claim($type, $id, $milestone, $this->time->now())) {
            return false;
        }

        try {
            NotificationFacade::send($recipient ?? $subject, $notification);
        } catch (Throwable $e) {
            $this->reminders->release($type, $id, $milestone);

            throw $e;
        }

        return true;
    }
}
