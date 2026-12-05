<?php

namespace Modules\Admin\Actions;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Identity\Actions\IssueVerificationCode;
use Modules\Identity\Actions\VerifyTurnstile;
use Modules\Identity\Enums\VerificationPurpose;
use Modules\Identity\Mail\VerificationCodeMail;
use Throwable;

/**
 * Admin sign-in step 1: CAPTCHA and password. Returns an opaque challenge id, never a token.
 */
class StartAdminSignIn
{
    public function __construct(
        private VerifyTurnstile $turnstile,
        private IssueVerificationCode $codes,
        private AuditLogger $audit,
    ) {}

    public function handle(string $email, string $password, ?string $captchaToken, ?string $ip): string
    {
        $email = mb_strtolower(trim($email));
        $rules = config('admin.sign_in');
        $accountKey = 'admin-sign-in:'.sha1($email);
        $ipKey = 'admin-sign-in-ip:'.$ip;
        $lockSeconds = $rules['lock_minutes'] * 60;

        foreach ([[$accountKey, $rules['max_wrong_passwords']], [$ipKey, $rules['ip_max_wrong_passwords']]] as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw new ApiException(ErrorCode::TooManyAttempts, meta: ['retry_after' => RateLimiter::availableIn($key)]);
            }
        }

        $this->turnstile->handle($captchaToken, $ip);

        $admin = Admin::where('email', $email)->first();

        if (! $admin || ! Hash::check($password, $admin->password)) {
            RateLimiter::hit($accountKey, $lockSeconds);
            RateLimiter::hit($ipKey, $lockSeconds);
            $this->audit->log('admin.sign_in_failed', $admin, new: ['email' => $email], reason: 'wrong_password', actor: $admin);

            throw new ApiException(ErrorCode::InvalidCredentials);
        }

        if (! $admin->isActive()) {
            throw new ApiException(ErrorCode::AccountDeactivated);
        }

        RateLimiter::clear($accountKey);

        $challengeId = Str::random(48);
        $code = $this->codes->handle($email, VerificationPurpose::AdminSignIn, $challengeId);

        try {
            Mail::to($admin->email)->send(new VerificationCodeMail($code, 'ar'));
        } catch (Throwable $e) {
            // The code step is never skipped: the Admin can still use a backup code.
            Log::error('Admin sign-in code email failed', ['admin_id' => $admin->id, 'error' => $e->getMessage()]);
        }

        return $challengeId;
    }
}
