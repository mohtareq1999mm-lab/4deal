<?php

namespace Modules\Notification\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\DatabaseNotification;

class EloquentNotificationRepository implements NotificationRepository
{
    public function paginateFor(Model $notifiable, int $perPage): LengthAwarePaginator
    {
        return $this->mine($notifiable)->latest()->latest('id')->paginate($perPage);
    }

    public function unreadCount(Model $notifiable): int
    {
        return $this->mine($notifiable)->whereNull('read_at')->count();
    }

    public function findFor(Model $notifiable, string $id): ?DatabaseNotification
    {
        return $this->mine($notifiable)->find($id);
    }

    public function markRead(DatabaseNotification $notification): void
    {
        $notification->markAsRead();
    }

    public function markAllRead(Model $notifiable): void
    {
        $this->mine($notifiable)->whereNull('read_at')->update(['read_at' => now()]);
    }

    /**
     * @return Builder<DatabaseNotification>
     */
    private function mine(Model $notifiable): Builder
    {
        return DatabaseNotification::query()->where('notifiable_type', $notifiable->getMorphClass())->where('notifiable_id', $notifiable->getKey());
    }
}
