<?php

namespace Modules\Notification\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;
use Modules\Identity\Models\User;

class EloquentNotificationRepository implements NotificationRepository
{
    public function paginateFor(int $userId, int $perPage): LengthAwarePaginator
    {
        return $this->mine($userId)->latest()->latest('id')->paginate($perPage);
    }

    public function unreadCount(int $userId): int
    {
        return $this->mine($userId)->whereNull('read_at')->count();
    }

    public function findFor(int $userId, string $id): ?DatabaseNotification
    {
        return $this->mine($userId)->find($id);
    }

    public function markRead(DatabaseNotification $notification): void
    {
        $notification->markAsRead();
    }

    public function markAllRead(int $userId): void
    {
        $this->mine($userId)->whereNull('read_at')->update(['read_at' => now()]);
    }

    /**
     * @return Builder<DatabaseNotification>
     */
    private function mine(int $userId): Builder
    {
        return DatabaseNotification::query()->where('notifiable_type', (new User)->getMorphClass())->where('notifiable_id', $userId);
    }
}
