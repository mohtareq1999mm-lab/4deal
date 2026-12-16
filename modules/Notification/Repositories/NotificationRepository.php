<?php

namespace Modules\Notification\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Notifications\DatabaseNotification;

interface NotificationRepository
{
    /**
     * @return LengthAwarePaginator<int, DatabaseNotification>
     */
    public function paginateFor(int $userId, int $perPage): LengthAwarePaginator;

    public function unreadCount(int $userId): int;

    public function findFor(int $userId, string $id): ?DatabaseNotification;

    public function markRead(DatabaseNotification $notification): void;

    public function markAllRead(int $userId): void;
}
