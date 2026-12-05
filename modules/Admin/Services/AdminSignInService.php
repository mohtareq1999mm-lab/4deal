<?php

namespace Modules\Admin\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Modules\Admin\Models\Admin;
use Modules\Admin\Repositories\AdminRepository;
use Modules\Audit\Actions\AuditLogger;
use Modules\Identity\Actions\IssueTokens;
use Modules\Identity\Actions\IssueVerificationCode;
use Modules\Identity\Actions\VerifyTurnstile;
use Modules\Identity\Actions\VerifyVerificationCode;
use Modules\Identity\Enums\VerificationPurpose;
use Modules\Identity\Mail\VerificationCodeMail;
use Modules\Identity\Models\VerificationCode;
use Modules\Identity\Repositories\VerificationCodeRepository;
use Modules\Identity\Support\TokenPair;
use Throwable;

/**
 * Admin sign-in in two steps. Step 1: CAPTCHA and password, answered with an opaque challenge id, never a token.
 * Step 2: challenge id plus the emailed code (or a backup code). Only here are tokens issued.
 */
class AdminSignInService
{
    public function __construct(
        private AdminRepository $admins,
        private VerificationCodeRepository $challenges,
        private AdminBackupCodeService $backupCodes,
        private VerifyTurnstile $turnstile,
        private IssueVerificationCode $codes,
        private VerifyVerificationCode $verify,
        private IssueTokens $tokens,
        private AuditLogger $audit,
    ) {}

    public function start(string $email, string $password, ?string $captchaToken, ?string $ip): string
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

        $admin = $this->admins->findByEmail($email);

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

    /**
     * @return array{0: Admin, 1: TokenPair}
     */
    public function complete(string $challengeId, ?string $code, ?string $backupCode = null): array
    {
        $challenge = $this->challenges->findByChallenge($challengeId, VerificationPurpose::AdminSignIn);
        $admin = $challenge ? $this->admins->findByEmail($challenge->email) : null;

        if (! $admin || $challenge->cancelled_at || $challenge->consumed_at) {
            throw new ApiException(ErrorCode::ChallengeInvalid);
        }

        try {
            if ($backupCode !== null && $backupCode !== '') {
                $this->useBackupCode($admin, $challenge, $backupCode);
            } else {
                $this->verify->handle($admin->email, VerificationPurpose::AdminSignIn, (string) $code, $challengeId);
            }
        } catch (ApiException $e) {
            $this->audit->log('admin.sign_in_failed', $admin, reason: $e->errorCode->value, actor: $admin);

            throw $e;
        }

        if (! $admin->isActive()) {
            throw new ApiException(ErrorCode::AccountDeactivated);
        }

        $pair = $this->tokens->handle('admin', $admin);
        $this->audit->log('admin.sign_in', $admin, actor: $admin);

        return [$admin, $pair];
    }

    private function useBackupCode(Admin $admin, VerificationCode $challenge, string $backupCode): void
    {
        if (! $this->backupCodes->consume($admin, $backupCode)) {
            throw new ApiException(ErrorCode::BackupCodeInvalid);
        }

        $this->challenges->consume($challenge);
        $this->audit->log('admin.backup_code_used', $admin, actor: $admin);
    }
}
