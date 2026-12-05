<?php

namespace Modules\Identity\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Identity\Http\Requests\GoogleSignInRequest;
use Modules\Identity\Http\Requests\RegisterRequest;
use Modules\Identity\Http\Requests\ResendCodeRequest;
use Modules\Identity\Http\Requests\UserSignInRequest;
use Modules\Identity\Http\Requests\VerifyEmailRequest;
use Modules\Identity\Http\Resources\TokenResource;
use Modules\Identity\Services\GoogleSignInService;
use Modules\Identity\Services\RegistrationService;
use Modules\Identity\Services\SessionService;
use Modules\Identity\Support\TokenPair;
use Symfony\Component\HttpFoundation\Cookie;

class AuthController extends Controller
{
    public function __construct(private RegistrationService $registration, private SessionService $sessions) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $user = $this->registration->register(
            $request->validated('email'),
            $request->validated('mobile'),
            $request->validated('password'),
            $request->validated('locale') ?? app()->getLocale(),
            $request->validated('captcha_token'),
            $request->ip(),
        );

        return ApiResponse::success(['status' => 'pending', 'email' => $user->email], status: 201);
    }

    public function verifyEmail(VerifyEmailRequest $request): JsonResponse
    {
        return $this->tokenResponse($this->registration->verifyEmail($request->validated('email'), $request->validated('code')));
    }

    public function resendCode(ResendCodeRequest $request): JsonResponse
    {
        $this->registration->resendCode($request->validated('email'), $request->ip());

        return ApiResponse::noContent();
    }

    public function login(UserSignInRequest $request): JsonResponse
    {
        return $this->tokenResponse($this->sessions->signIn($request->validated('login'), $request->validated('password'), $request->ip()));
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

    public function refresh(Request $request): JsonResponse
    {
        $token = $request->cookie(config('identity.sessions.api.cookie'));

        return $this->tokenResponse($this->sessions->refresh('api', is_string($token) ? $token : null));
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->cookie(config('identity.sessions.api.cookie'));

        $this->sessions->signOut(is_string($token) ? $token : null, $request->boolean('all_devices'), $request->user('api'));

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
