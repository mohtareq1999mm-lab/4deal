<?php

namespace Modules\Notification\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Identity\Models\User;
use Modules\Notification\Http\Requests\ListNotificationsRequest;
use Modules\Notification\Http\Resources\NotificationResource;
use Modules\Notification\Services\NotificationService;

class NotificationController extends Controller
{
    public function __construct(private NotificationService $notifications) {}

    /**
     * List my notifications
     *
     * The signed-in account's own notifications, newest first. `type` names the notification kind and `data` holds its content; `read_at` is null while unread.
     *
     * **Permission:** signed-in user (user bearer token) on `me/notifications`, or signed-in Admin (Admin bearer token) on `admin/notifications`; no Admin permission.
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `per_page` is out of range.
     * - 401 `auth.unauthenticated`: no valid token.
     *
     * **Tests:** TC-E11-01-02, TC-E5-03-09.
     *
     * @errors validation.failed
     */
    #[Response(200, 'A page of the user\'s notifications (`meta` has `page`, `per_page`, `total`, `last_page`).')]
    public function index(ListNotificationsRequest $request): JsonResponse
    {
        $page = $this->notifications->paginate($this->account($request), ApiResponse::perPage($request));

        return ApiResponse::success(NotificationResource::collection($page->items())->resolve(), ApiResponse::pageMeta($page));
    }

    /**
     * Count my unread notifications
     *
     * `unread` is the number of the signed-in user's notifications that are not read yet.
     *
     * **Permission:** signed-in user (user bearer token) on `me/notifications`, or signed-in Admin (Admin bearer token) on `admin/notifications`; no Admin permission.
     *
     * **Errors:** only the common ones (401 `auth.unauthenticated`).
     *
     * **Tests:** TC-E11-01-03.
     */
    #[Response(200, 'The unread count, as `{"unread": 3}`.')]
    public function unreadCount(Request $request): JsonResponse
    {
        return ApiResponse::success(['unread' => $this->notifications->unreadCount($this->account($request))]);
    }

    /**
     * Mark a notification read
     *
     * Marks one of the signed-in user's notifications read. Marking a read notification again changes nothing. Another user's notification answers 404.
     *
     * **Permission:** signed-in user (user bearer token) on `me/notifications`, or signed-in Admin (Admin bearer token) on `admin/notifications`; no Admin permission.
     *
     * **Errors**
     *
     * - 404 `http.not_found`: no such notification, or it is not yours (a User never sees an Admin's notification, nor the reverse).
     * - 401 `auth.unauthenticated`: no valid token.
     *
     * **Tests:** TC-E11-01-04, TC-E11-01-06, TC-E5-03-10.
     *
     * @errors http.not_found
     */
    #[Response(200, 'The notification, now read.')]
    public function read(Request $request, string $notification): JsonResponse
    {
        return ApiResponse::success(new NotificationResource($this->notifications->markRead($this->account($request), $notification)));
    }

    /**
     * Mark all my notifications read
     *
     * Marks every unread notification of the signed-in user read, so the unread count becomes 0.
     *
     * **Permission:** signed-in user (user bearer token) on `me/notifications`, or signed-in Admin (Admin bearer token) on `admin/notifications`; no Admin permission.
     *
     * **Errors:** only the common ones (401 `auth.unauthenticated`).
     *
     * **Tests:** TC-E11-01-05.
     */
    #[Response(200, 'Done; the unread count is now 0.')]
    public function readAll(Request $request): JsonResponse
    {
        $this->notifications->markAllRead($this->account($request));

        return ApiResponse::success(['unread' => 0]);
    }

    private function account(Request $request): User|Admin
    {
        /** @var User|Admin */
        return $request->user();
    }
}
