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

    public function index(Request $request): JsonResponse
    {
        $admins = $this->admins->list(ApiResponse::perPage($request));

        return ApiResponse::success(
            AdminResource::collection($admins->getCollection())->resolve(),
            ['page' => $admins->currentPage(), 'per_page' => $admins->perPage(), 'total' => $admins->total(), 'last_page' => $admins->lastPage()],
        );
    }

    public function invite(InviteAdminRequest $request): JsonResponse
    {
        $admin = $this->invitations->invite($this->admin($request), $request->validated('email'), $request->validated('name'), array_map('intval', $request->validated('roles')));

        return ApiResponse::success(new AdminResource($admin), status: 201);
    }

    public function deactivate(Request $request, Admin $admin): JsonResponse
    {
        return ApiResponse::success(new AdminResource($this->admins->deactivate($this->admin($request), $admin)));
    }

    public function newInvitationCode(InvitationCodeRequest $request): JsonResponse
    {
        $this->invitations->resendCode($request->validated('invitation'));

        return ApiResponse::noContent();
    }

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
