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

    /**
     * Admin sign-in, step 1
     *
     * Checks email, password and the captcha, then emails a one-time code. Returns a `challenge_id` to send to `verify`.
     *
     * @errors auth.invalid_credentials auth.captcha_failed auth.too_many_attempts auth.account_deactivated
     */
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

    /**
     * Admin sign-in, step 2
     *
     * Sends the `challenge_id` with the emailed `code` or one `backup_code`. Returns the access token and `must_change_password`, and sets the `refresh` cookie.
     *
     * @errors auth.code_invalid auth.code_expired auth.code_burned auth.backup_code_invalid auth.challenge_invalid auth.too_many_attempts
     */
    public function verify(AdminVerifyRequest $request): JsonResponse
    {
        [$admin, $pair] = $this->signIn->complete($request->validated('challenge_id'), $request->validated('code'), $request->validated('backup_code'));

        return $this->tokenResponse($pair, ['must_change_password' => $admin->must_change_password]);
    }

    /**
     * Refresh the Admin session
     *
     * Uses the `refresh` cookie (no body) to issue a new access token and rotate the cookie. Reusing an old cookie ends the whole session family.
     *
     * @errors auth.token_expired auth.refresh_reused auth.account_deactivated
     */
    public function refresh(Request $request): JsonResponse
    {
        $token = $request->cookie(config('identity.sessions.admin.cookie'));

        return $this->tokenResponse($this->sessions->refresh('admin', is_string($token) ? $token : null));
    }

    /**
     * Admin sign-out
     *
     * Revokes this session's refresh token and clears the cookie. Send `all_devices: true` to end every session.
     */
    public function logout(Request $request): JsonResponse
    {
        $token = $request->cookie(config('identity.sessions.admin.cookie'));

        $this->sessions->signOut(is_string($token) ? $token : null, $request->boolean('all_devices'), $request->user('admin'));

        if ($request->user('admin')) {
            Auth::guard('admin')->logout();
        }

        return ApiResponse::message('logged_out')->withCookie($this->refreshCookie('', 0));
    }

    /**
     * Change the Admin password
     *
     * Sets a new password (minimum 12 characters), signs out the Admin's other sessions and emails a notice. The forced first change also returns the 8 one-time backup codes, shown once.
     */
    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $token = $request->cookie(config('identity.sessions.admin.cookie'));

        return ApiResponse::success(['backup_codes' => $this->admins->changePassword($request->user('admin'), $request->validated('password'), is_string($token) ? $token : null)]);
    }

    /**
     * Regenerate backup codes
     *
     * Replaces all backup codes of the signed-in Admin with 8 new ones, shown once. Old codes stop working.
     */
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
