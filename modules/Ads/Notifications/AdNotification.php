<?php

namespace Modules\Ads\Notifications;

use Modules\Identity\Models\User;

/**
 * An owner notification about one ad.
 */
abstract class AdNotification extends AdOwnerNotification
{
    public function __construct(public int $adId, public string $adTitle)
    {
        parent::__construct();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(User $notifiable): array
    {
        return ['ad_id' => $this->adId] + parent::toArray($notifiable);
    }

    protected function params(): array
    {
        return ['title' => $this->adTitle];
    }
}
