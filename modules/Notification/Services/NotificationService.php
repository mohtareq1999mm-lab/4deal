<?php

namespace Modules\Notification\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Notifications\DatabaseNotification;
use Modules\Admin\Models\Admin;
use Modules\Identity\Models\User;
use Modules\Notification\Repositories\NotificationRepository;

/**
 * The in-app notifications of one account, a User or an Admin.
 */
class NotificationService
{
    public function __construct(private NotificationRepository $notifications) {}

    /**
     * @return LengthAwarePaginator<int, DatabaseNotification>
     */
    public function paginate(User|Admin $account, int $perPage): LengthAwarePaginator
    {
        return $this->notifications->paginateFor($account, $perPage);
    }

    public function unreadCount(User|Admin $account): int
    {
        return $this->notifications->unreadCount($account);
    }

    /**
     * @throws ApiException
     */
    public function markRead(User|Admin $account, string $id): DatabaseNotification
    {
        $notification = $this->notifications->findFor($account, $id) ?? throw new ApiException(ErrorCode::NotFound);
        $this->notifications->markRead($notification);

        return $notification;
    }

    public function markAllRead(User|Admin $account): void
    {
        $this->notifications->markAllRead($account);
    }
}
