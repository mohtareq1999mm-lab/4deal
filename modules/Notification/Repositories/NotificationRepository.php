<?php

namespace Modules\Notification\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\DatabaseNotification;

interface NotificationRepository
{
    /**
     * @return LengthAwarePaginator<int, DatabaseNotification>
     */
    public function paginateFor(Model $notifiable, int $perPage): LengthAwarePaginator;

    public function unreadCount(Model $notifiable): int;

    public function findFor(Model $notifiable, string $id): ?DatabaseNotification;

    public function markRead(DatabaseNotification $notification): void;

    public function markAllRead(Model $notifiable): void;
}
