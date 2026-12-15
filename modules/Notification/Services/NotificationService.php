<?php

namespace Modules\Notification\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Notifications\DatabaseNotification;
use Modules\Identity\Models\User;
use Modules\Notification\Repositories\NotificationRepository;

class NotificationService
{
    public function __construct(private NotificationRepository $notifications) {}

    /**
     * @return LengthAwarePaginator<int, DatabaseNotification>
     */
    public function paginate(User $user, int $perPage): LengthAwarePaginator
    {
        return $this->notifications->paginateFor($user->id, $perPage);
    }

    public function unreadCount(User $user): int
    {
        return $this->notifications->unreadCount($user->id);
    }

    /**
     * @throws ApiException
     */
    public function markRead(User $user, string $id): DatabaseNotification
    {
        $notification = $this->notifications->findFor($user->id, $id) ?? throw new ApiException(ErrorCode::NotFound);
        $this->notifications->markRead($notification);

        return $notification;
    }

    public function markAllRead(User $user): void
    {
        $this->notifications->markAllRead($user->id);
    }
}
