<?php

namespace Modules\Admin\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Actions\AcceptInvitation;
use Modules\Admin\Actions\DeactivateAdmin;
use Modules\Admin\Actions\InviteAdmin;
use Modules\Admin\Actions\SendInvitationCode;
use Modules\Admin\Http\Requests\AcceptInvitationRequest;
use Modules\Admin\Http\Requests\InvitationCodeRequest;
use Modules\Admin\Http\Requests\InviteAdminRequest;
use Modules\Admin\Http\Resources\AdminResource;
use Modules\Admin\Models\Admin;

class AdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $admins = Admin::query()->with('roles')->orderBy('id')->paginate(ApiResponse::perPage($request));

        return ApiResponse::success(
            AdminResource::collection($admins->getCollection())->resolve(),
            ['page' => $admins->currentPage(), 'per_page' => $admins->perPage(), 'total' => $admins->total(), 'last_page' => $admins->lastPage()],
        );
    }

    public function invite(InviteAdminRequest $request, InviteAdmin $invite): JsonResponse
    {
        $admin = $invite->handle($this->admin($request), $request->validated('email'), $request->validated('name'), array_map('intval', $request->validated('roles')));

        return ApiResponse::success(new AdminResource($admin->load('roles')), status: 201);
    }

    public function deactivate(Request $request, Admin $admin, DeactivateAdmin $deactivate): JsonResponse
    {
        return ApiResponse::success(new AdminResource($deactivate->handle($this->admin($request), $admin)->load('roles')));
    }

    public function newInvitationCode(InvitationCodeRequest $request, SendInvitationCode $invitations): JsonResponse
    {
        $invitations->handle($invitations->resolve($request->validated('invitation')));

        return ApiResponse::noContent();
    }

    public function acceptInvitation(AcceptInvitationRequest $request, AcceptInvitation $accept): JsonResponse
    {
        return ApiResponse::success(['backup_codes' => $accept->handle($request->validated('invitation'), $request->validated('code'), $request->validated('password'))]);
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user('admin');
    }
}
