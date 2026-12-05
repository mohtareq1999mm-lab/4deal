<?php

namespace Modules\Identity\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiException;
use App\Support\Api\ApiResponse;
use App\Support\Api\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Identity\Actions\RegisterUser;
use Modules\Identity\Actions\ResendRegistrationCode;
use Modules\Identity\Actions\RevokeTokens;
use Modules\Identity\Actions\RotateRefreshToken;
use Modules\Identity\Actions\SignInUser;
use Modules\Identity\Actions\VerifyRegistration;
use Modules\Identity\Http\Requests\GoogleSignInRequest;
use Modules\Identity\Http\Requests\RegisterRequest;
use Modules\Identity\Http\Requests\ResendCodeRequest;
use Modules\Identity\Http\Requests\UserSignInRequest;
use Modules\Identity\Http\Requests\VerifyEmailRequest;
use Modules\Identity\Http\Resources\TokenResource;
use Modules\Identity\Services\GoogleSignInService;
use Modules\Identity\Support\TokenPair;
use Symfony\Component\HttpFoundation\Cookie;

class AuthController extends Controller
{
    public function register(RegisterRequest $request, RegisterUser $register): JsonResponse
    {
        $user = $register->handle(
            $request->validated('email'),
            $request->validated('mobile'),
            $request->validated('password'),
            $request->validated('locale') ?? app()->getLocale(),
            $request->validated('captcha_token'),
            $request->ip(),
        );

        return ApiResponse::success(['status' => 'pending', 'email' => $user->email], status: 201);
    }

    public function verifyEmail(VerifyEmailRequest $request, VerifyRegistration $verify): JsonResponse
    {
        return $this->tokenResponse($verify->handle($request->validated('email'), $request->validated('code')));
    }

    public function resendCode(ResendCodeRequest $request, ResendRegistrationCode $resend): JsonResponse
    {
        $resend->handle($request->validated('email'), $request->ip());

        return ApiResponse::noContent();
    }

    public function login(UserSignInRequest $request, SignInUser $signIn): JsonResponse
    {
        return $this->tokenResponse($signIn->handle($request->validated('login'), $request->validated('password'), $request->ip()));
    }

    /**
     * Sign up or sign in with Google
     *
     * Checks the Google ID token on the server and signs the person in. A new person must send
     * `accepted_terms`. A verified email that matches an account links to it, and a pending account is
     * activated with its password discarded. Admins cannot use Google. Returns the access token and sets the refresh cookie.
     */
    public function google(GoogleSignInRequest $request, GoogleSignInService $google): JsonResponse
    {
        return $this->tokenResponse($google->handle(
            $request->validated('id_token'),
            (bool) $request->validated('accepted_terms'),
            $request->validated('locale') ?? app()->getLocale(),
        ));
    }

    public function refresh(Request $request, RotateRefreshToken $rotate): JsonResponse
    {
        $token = $request->cookie(config('identity.sessions.api.cookie'));

        if (! is_string($token) || $token === '') {
            throw new ApiException(ErrorCode::Unauthenticated);
        }

        return $this->tokenResponse($rotate->handle('api', $token));
    }

    public function logout(Request $request, RevokeTokens $revoke): JsonResponse
    {
        $token = $request->cookie(config('identity.sessions.api.cookie'));

        if (is_string($token) && $token !== '') {
            $revoke->forToken($token);
        }

        if ($request->boolean('all_devices')) {
            $revoke->forAccount($request->user('api'));
        }

        Auth::guard('api')->logout();

        return ApiResponse::noContent()->withCookie($this->refreshCookie('', 1));
    }

    private function tokenResponse(TokenPair $pair): JsonResponse
    {
        return ApiResponse::success((new TokenResource($pair))->resolve())
            ->withCookie($this->refreshCookie($pair->refreshToken, $pair->refreshExpiresAt));
    }

    private function refreshCookie(string $value, \DateTimeInterface|int $expires): Cookie
    {
        $session = config('identity.sessions.api');

        return new Cookie($session['cookie'], $value, $expires, $session['path'], null, true, true, false, 'lax');
    }
}
