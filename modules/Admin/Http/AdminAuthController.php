<?php

namespace Modules\Admin\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Admin\Http\Requests\AdminSignInRequest;
use Modules\Admin\Http\Requests\AdminVerifyRequest;
use Modules\Admin\Http\Requests\ChangePasswordRequest;
use Modules\Admin\Services\AdminService;
use Modules\Admin\Services\AdminSignInService;
use Modules\Identity\Http\Resources\TokenResource;
use Modules\Identity\Services\SessionService;
use Modules\Identity\Support\TokenPair;
use Symfony\Component\HttpFoundation\Cookie;

class AdminAuthController extends Controller
{
    public function __construct(
        private AdminSignInService $signIn,
        private AdminService $admins,
        private SessionService $sessions,
    ) {}

    public function login(AdminSignInRequest $request): JsonResponse
    {
        $challengeId = $this->signIn->start(
            $request->validated('email'),
            $request->validated('password'),
            $request->validated('captcha_token'),
            $request->ip(),
        );

        return ApiResponse::success(['challenge_id' => $challengeId]);
    }

    public function verify(AdminVerifyRequest $request): JsonResponse
    {
        [$admin, $pair] = $this->signIn->complete($request->validated('challenge_id'), $request->validated('code'), $request->validated('backup_code'));

        return $this->tokenResponse($pair, ['must_change_password' => $admin->must_change_password]);
    }

    public function refresh(Request $request): JsonResponse
    {
        $token = $request->cookie(config('identity.sessions.admin.cookie'));

        return $this->tokenResponse($this->sessions->refresh('admin', is_string($token) ? $token : null));
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->cookie(config('identity.sessions.admin.cookie'));

        $this->sessions->signOut(is_string($token) ? $token : null, $request->boolean('all_devices'), $request->user('admin'));

        Auth::guard('admin')->logout();

        return ApiResponse::noContent()->withCookie($this->refreshCookie('', 0));
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        return ApiResponse::success(['backup_codes' => $this->admins->changePassword($request->user('admin'), $request->validated('password'))]);
    }

    public function regenerateBackupCodes(Request $request): JsonResponse
    {
        return ApiResponse::success(['backup_codes' => $this->admins->regenerateBackupCodes($request->user('admin'))]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function tokenResponse(TokenPair $pair, array $extra = []): JsonResponse
    {
        $minutes = max(1, (int) ceil(now()->diffInSeconds($pair->refreshExpiresAt, false) / 60));
        $data = (new TokenResource($pair))->resolve() + $extra;

        return ApiResponse::success($data)->withCookie($this->refreshCookie($pair->refreshToken, $minutes));
    }

    private function refreshCookie(string $value, int $minutes): Cookie
    {
        $session = config('identity.sessions.admin');

        return cookie($session['cookie'], $value, $minutes, $session['path'], null, true, true, false, 'lax');
    }
}
