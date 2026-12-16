<?php

namespace Modules\Notification\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Arr;
use Modules\Admin\Models\Admin;
use Modules\Identity\Models\User;

/**
 * Something a module tells an account (a User or an Admin) in the app (`database`) and by email, in its language (`ar` when the account has none). A subclass for an Admin that gets no email overrides `via`. Queued after commit,
 * so a rolled-back change sends nothing. The module's mailable is the email. The app text is not stored: the row keeps
 * `event` and `params`, and the Notification module builds `notifications.<event>` in the reader's locale at read time.
 * The queue is the notification's: the mailable is sent in place, never queued again.
 */
abstract class AccountNotification extends Notification implements ShouldQueueAfterCommit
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

    public function toMail(User|Admin $notifiable): Mailable
    {
        return $this->mailable($notifiable->locale ?? 'ar')->to($notifiable->email);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(User|Admin $notifiable): array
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
