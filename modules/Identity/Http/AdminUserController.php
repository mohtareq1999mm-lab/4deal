<?php

namespace Modules\Identity\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Http\Requests\SuspendUserRequest;
use Modules\Identity\Http\Requests\UserIndexRequest;
use Modules\Identity\Http\Resources\UserResource;
use Modules\Identity\Services\UserAdministrationService;

class AdminUserController extends Controller
{
    public function __construct(private UserAdministrationService $users) {}

    /**
     * List users
     *
     * Newest first. Search by part of the email or mobile number and filter by status. Needs users.view.
     */
    public function index(UserIndexRequest $request): JsonResponse
    {
        $status = $request->validated('status');
        $users = $this->users->list($request->validated('search'), $status ? UserStatus::from($status) : null, ApiResponse::perPage($request));

        return ApiResponse::success(
            UserResource::collection($users->items())->resolve(),
            ['page' => $users->currentPage(), 'per_page' => $users->perPage(), 'total' => $users->total(), 'last_page' => $users->lastPage()],
        );
    }

    /**
     * Show a user
     *
     * Account details of one user. Needs users.view.
     */
    public function show(int $user): JsonResponse
    {
        return ApiResponse::success(new UserResource($this->users->details($user)));
    }

    /**
     * Suspend a user
     *
     * Only an active account can be suspended. A reason is required and is audited. The user is signed out
     * everywhere and refused within 1 minute, and sees the suspension message after entering the correct password.
     * Needs users.suspend.
     */
    public function suspend(SuspendUserRequest $request, int $user): JsonResponse
    {
        return ApiResponse::success(new UserResource($this->users->suspend($this->admin($request), $user, $request->validated('reason'))));
    }

    /**
     * Reactivate a user
     *
     * Only a suspended account can be reactivated. Sign-in works again right away. Audited. Needs users.activate.
     */
    public function reactivate(Request $request, int $user): JsonResponse
    {
        return ApiResponse::success(new UserResource($this->users->reactivate($this->admin($request), $user)));
    }

    /**
     * Release a mobile number
     *
     * Clears the mobile number of a pending or active account so its rightful owner can register it. The Admin never
     * types a number. The user is emailed, MobileReleased is raised and the action is audited. The account stays in
     * the "number missing" state until the user adds a number. Needs users.release_mobile.
     */
    public function releaseMobile(Request $request, int $user): JsonResponse
    {
        return ApiResponse::success(new UserResource($this->users->releaseMobile($this->admin($request), $user)));
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user('admin');
    }
}
