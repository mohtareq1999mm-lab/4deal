<?php

namespace Modules\Admin\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiException;
use App\Support\Api\ApiResponse;
use App\Support\Api\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Admin\Actions\ChangeAdminPassword;
use Modules\Admin\Actions\CompleteAdminSignIn;
use Modules\Admin\Actions\GenerateBackupCodes;
use Modules\Admin\Actions\StartAdminSignIn;
use Modules\Admin\Http\Requests\AdminSignInRequest;
use Modules\Admin\Http\Requests\AdminVerifyRequest;
use Modules\Admin\Http\Requests\ChangePasswordRequest;
use Modules\Audit\Actions\AuditLogger;
use Modules\Identity\Actions\RevokeTokens;
use Modules\Identity\Actions\RotateRefreshToken;
use Modules\Identity\Http\Resources\TokenResource;
use Modules\Identity\Support\TokenPair;
use Symfony\Component\HttpFoundation\Cookie;

class AdminAuthController extends Controller
{
    public function login(AdminSignInRequest $request, StartAdminSignIn $signIn): JsonResponse
    {
        $challengeId = $signIn->handle(
            $request->validated('email'),
            $request->validated('password'),
            $request->validated('captcha_token'),
            $request->ip(),
        );

        return ApiResponse::success(['challenge_id' => $challengeId]);
    }

    public function verify(AdminVerifyRequest $request, CompleteAdminSignIn $signIn): JsonResponse
    {
        [$admin, $pair] = $signIn->handle($request->validated('challenge_id'), $request->validated('code'), $request->validated('backup_code'));

        return $this->tokenResponse($pair, ['must_change_password' => $admin->must_change_password]);
    }

    public function refresh(Request $request, RotateRefreshToken $rotate): JsonResponse
    {
        $token = $request->cookie(config('identity.sessions.admin.cookie'));

        if (! is_string($token) || $token === '') {
            throw new ApiException(ErrorCode::Unauthenticated);
        }

        return $this->tokenResponse($rotate->handle('admin', $token));
    }

    public function logout(Request $request, RevokeTokens $revoke): JsonResponse
    {
        $token = $request->cookie(config('identity.sessions.admin.cookie'));

        if (is_string($token) && $token !== '') {
            $revoke->forToken($token);
        }

        if ($request->boolean('all_devices')) {
            $revoke->forAccount($request->user('admin'));
        }

        Auth::guard('admin')->logout();

        return ApiResponse::noContent()->withCookie($this->refreshCookie('', 0));
    }

    public function changePassword(ChangePasswordRequest $request, ChangeAdminPassword $change): JsonResponse
    {
        return ApiResponse::success(['backup_codes' => $change->handle($request->user('admin'), $request->validated('password'))]);
    }

    public function regenerateBackupCodes(Request $request, GenerateBackupCodes $generate, AuditLogger $audit): JsonResponse
    {
        $admin = $request->user('admin');
        $codes = $generate->handle($admin);
        $audit->log('admin.backup_codes_regenerated', $admin, actor: $admin);

        return ApiResponse::success(['backup_codes' => $codes]);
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
