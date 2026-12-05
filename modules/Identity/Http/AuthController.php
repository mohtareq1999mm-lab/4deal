<?php

namespace Modules\Identity\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Modules\Identity\Actions\RegisterUser;
use Modules\Identity\Actions\ResendRegistrationCode;
use Modules\Identity\Actions\VerifyRegistration;
use Modules\Identity\Http\Requests\RegisterRequest;
use Modules\Identity\Http\Requests\ResendCodeRequest;
use Modules\Identity\Http\Requests\VerifyEmailRequest;
use Modules\Identity\Http\Resources\TokenResource;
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
        $pair = $verify->handle($request->validated('email'), $request->validated('code'));

        $session = config('identity.sessions.api');
        $minutes = max(1, (int) ceil(now()->diffInSeconds($pair->refreshExpiresAt, false) / 60));
        $cookie = new Cookie($session['cookie'], $pair->refreshToken, now()->addMinutes($minutes), $session['path'], null, true, true, false, 'lax');

        return ApiResponse::success((new TokenResource($pair))->resolve())->withCookie($cookie);
    }

    public function resendCode(ResendCodeRequest $request, ResendRegistrationCode $resend): JsonResponse
    {
        $resend->handle($request->validated('email'), $request->ip());

        return ApiResponse::noContent();
    }
}
