<?php

namespace Modules\Ads\Notifications;

use Modules\Admin\Models\Admin;
use Modules\Identity\Models\User;
use Modules\Notification\Notifications\AccountNotification;

/**
 * An owner notification about one ad.
 */
abstract class AdNotification extends AccountNotification
{
    public function __construct(public int $adId, public string $adTitle)
    {
        parent::__construct();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(User|Admin $notifiable): array
    {
        return ['ad_id' => $this->adId] + parent::toArray($notifiable);
    }

    protected function params(): array
    {
        return ['title' => $this->adTitle];
    }
}
