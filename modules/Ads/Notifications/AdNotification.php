<?php

namespace Modules\Ads\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Notification;
use Modules\Identity\Models\User;

/**
 * One Ads event told to the owner in the app (`database`) and by email, in the owner's language. Queued after commit,
 * so a rolled-back change sends nothing. The Ads mailable is the email; the app text is `notifications.<event>`.
 */
abstract class AdNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public int $adId, public string $adTitle)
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
        return ['event' => $this->event(), 'ad_id' => $this->adId, 'message' => __('notifications.'.$this->event(), $this->params($notifiable->locale), $notifiable->locale)];
    }

    abstract protected function event(): string;

    abstract protected function mailable(string $locale): Mailable;

    /**
     * @return array<string, mixed>
     */
    protected function params(string $locale): array
    {
        return ['title' => $this->adTitle];
    }

    /**
     * @param  array<string, string>  $names  Category name by locale.
     */
    protected function localized(array $names, string $locale): string
    {
        return $names[$locale] ?? $names['ar'];
    }
}
