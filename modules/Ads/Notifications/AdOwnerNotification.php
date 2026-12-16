<?php

namespace Modules\Ads\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Arr;
use Modules\Identity\Models\User;

/**
 * Something Ads tells the owner in the app (`database`) and by email, in the owner's language. Queued after commit,
 * so a rolled-back change sends nothing. The Ads mailable is the email. The app text is not stored: the row keeps
 * `event` and `params`, and the Notification module builds `notifications.<event>` in the reader's locale at read time.
 * The queue is the notification's: the mailable is sent in place, never queued again.
 */
abstract class AdOwnerNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct()
    {
        $this->onQueue('default');
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(User $notifiable): Mailable
    {
        return $this->mailable($notifiable->locale)->to($notifiable->email);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(User $notifiable): array
    {
        return ['event' => $this->event(), 'params' => $this->params()];
    }

    abstract protected function event(): string;

    abstract protected function mailable(string $locale): Mailable;

    /**
     * Raw values for the app text (category names stay a map by locale).
     *
     * @return array<string, mixed>
     */
    abstract protected function params(): array;

    /**
     * @param  array<string, string>  $names  Category name by locale.
     */
    protected function localized(array $names, string $locale): string
    {
        return $names[$locale] ?? $names['ar'] ?? (string) Arr::first($names, default: '');
    }
}
