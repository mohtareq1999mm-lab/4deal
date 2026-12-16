<?php

namespace Modules\Notification\Notifications;

use Illuminate\Notifications\Notification;

/**
 * The minimal notification type, to exercise the store and API before the real events arrive.
 */
class TestNotification extends Notification
{
    public function __construct(public string $message) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{message: string}
     */
    public function toArray(object $notifiable): array
    {
        return ['message' => $this->message];
    }
}
