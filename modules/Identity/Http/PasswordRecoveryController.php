<?php

namespace Modules\Identity\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Modules\Identity\Http\Requests\ForgotPasswordRequest;
use Modules\Identity\Http\Requests\ResetPasswordRequest;
use Modules\Identity\Services\PasswordRecoveryService;

class PasswordRecoveryController extends Controller
{
    public function __construct(private PasswordRecoveryService $recovery) {}

    /**
     * Request a password recovery code
     *
     * Checks the Turnstile token, then emails a 6-digit code (purpose password_recovery) to an active account.
     * The answer is the same whether or not the account exists, and the same rate limits apply.
     * Google-only accounts can use it to create their first password.
     */
    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        $this->recovery->requestCode($request->validated('email'), $request->validated('captcha_token'), $request->ip());

        return ApiResponse::message('recovery_code_sent');
    }

    /**
     * Set a new password with a recovery code
     *
     * The new password is accepted only with a valid, unused, unexpired code. It signs the account out
     * of every device and emails a notice. Sign in again with the new password.
     */
    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $this->recovery->resetPassword($request->validated('email'), $request->validated('code'), $request->validated('password'));

        return ApiResponse::message('password_reset');
    }
}
