<?php

namespace Modules\Notification\Services;

use App\Support\Time\BusinessTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Str;
use Modules\Notification\Repositories\ReminderRepository;
use Throwable;

/**
 * Sends a reminder once per (subject, milestone). The caller decides when a milestone is due
 * (Africa/Cairo dates, see BusinessTime); the key holds no date, so midnight and missed days cannot double-send.
 *
 * The key is claimed before the send and marked delivered when `NotificationSent` fires (see `markDelivered`).
 * While a claim is younger than the lease nobody else sends; a claim that never delivered (the queued job failed
 * for good, or the process died) can be taken again after the lease. A delivered key is never sent again.
 */
class ReminderService
{
    /** Longer than the retries of one queued send, so a job still retrying is not sent twice. */
    public const LEASE_SECONDS = 7200;

    public function __construct(private ReminderRepository $reminders, private BusinessTime $time) {}

    /**
     * Claim, then send. A send that throws at once releases the claim so a retry can send.
     * $recipient defaults to the subject.
     *
     * @throws Throwable
     */
    public function sendOnce(Model $subject, string $milestone, Notification $notification, ?object $recipient = null): bool
    {
        $type = $subject->getMorphClass();
        $id = (string) $subject->getKey();
        $notification->id = (string) Str::uuid();

        if (! $this->reminders->claim($type, $id, $milestone, $notification->id, $this->time->now(), self::LEASE_SECONDS)) {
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

    /**
     * Listener for `NotificationSent`: the first channel delivered marks the reminder as sent.
     */
    public function markDelivered(NotificationSent $event): void
    {
        $this->reminders->markSent((string) $event->notification->id, $this->time->now());
    }
}
