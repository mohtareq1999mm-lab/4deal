<?php

namespace Modules\Admin\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Http\Requests\AcceptInvitationRequest;
use Modules\Admin\Http\Requests\InvitationCodeRequest;
use Modules\Admin\Http\Requests\InviteAdminRequest;
use Modules\Admin\Http\Resources\AdminResource;
use Modules\Admin\Models\Admin;
use Modules\Admin\Services\AdminInvitationService;
use Modules\Admin\Services\AdminService;

class AdminController extends Controller
{
    public function __construct(private AdminService $admins, private AdminInvitationService $invitations) {}

    /**
     * List Admins
     *
     * Paginated list of Admins with name, email, status and roles. Needs `admins.view`.
     */
    public function index(Request $request): JsonResponse
    {
        $admins = $this->admins->list(ApiResponse::perPage($request));

        return ApiResponse::success(
            AdminResource::collection($admins->getCollection()),
            ['page' => $admins->currentPage(), 'per_page' => $admins->perPage(), 'total' => $admins->total(), 'last_page' => $admins->lastPage()],
        );
    }

    /**
     * Invite an Admin
     *
     * Creates an invited Admin with the given roles and emails an invitation. The inviter must hold every permission of those roles. Needs `admins.invite`.
     *
     * @errors authz.cannot_grant_unheld_permission
     */
    public function invite(InviteAdminRequest $request): JsonResponse
    {
        $admin = $this->invitations->invite($this->admin($request), $request->validated('email'), $request->validated('name'), array_map('intval', $request->validated('roles')));

        return ApiResponse::success(new AdminResource($admin), status: 201);
    }

    /**
     * Deactivate an Admin
     *
     * Blocks sign-in and revokes every session of the Admin. The last active Super Admin cannot be deactivated. Needs `admins.deactivate`.
     *
     * @errors authz.last_super_admin
     */
    public function deactivate(Request $request, Admin $admin): JsonResponse
    {
        return ApiResponse::success(new AdminResource($this->admins->deactivate($this->admin($request), $admin)));
    }

    /**
     * Send a new invitation code
     *
     * Public. Emails a fresh code for the invitation id received in the invitation email. Always answers 200 with the same message.
     *
     * @errors auth.too_many_attempts
     */
    public function newInvitationCode(InvitationCodeRequest $request): JsonResponse
    {
        $this->invitations->resendCode($request->validated('invitation'));

        return ApiResponse::message('invitation_code_sent');
    }

    /**
     * Accept an invitation
     *
     * Public. Checks the invitation id and emailed code, sets the password, activates the Admin and returns 8 backup codes, shown once. An invitation works once.
     *
     * @errors auth.code_invalid auth.code_expired auth.code_burned
     */
    public function acceptInvitation(AcceptInvitationRequest $request): JsonResponse
    {
        return ApiResponse::success(['backup_codes' => $this->invitations->accept($request->validated('invitation'), $request->validated('code'), $request->validated('password'))]);
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user('admin');
    }
}
