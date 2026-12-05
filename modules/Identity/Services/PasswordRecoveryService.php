<?php

namespace Modules\Identity\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Modules\Identity\Actions\IssueVerificationCode;
use Modules\Identity\Actions\RevokeTokens;
use Modules\Identity\Actions\VerifyTurnstile;
use Modules\Identity\Actions\VerifyVerificationCode;
use Modules\Identity\Enums\VerificationPurpose;
use Modules\Identity\Mail\PasswordChangedMail;
use Modules\Identity\Mail\VerificationCodeMail;
use Modules\Identity\Repositories\UserRepository;

/**
 * Password recovery by email code (D16, D19). The answer never shows whether the account exists:
 * a code is issued, and so rate-limited, for every email; only an active account gets the mail.
 */
class PasswordRecoveryService
{
    public function __construct(
        private UserRepository $users,
        private VerifyTurnstile $turnstile,
        private IssueVerificationCode $issueCode,
        private VerifyVerificationCode $verifyCode,
        private RevokeTokens $revoke,
    ) {}

    public function requestCode(string $email, ?string $captchaToken, ?string $ip): void
    {
        $this->turnstile->handle($captchaToken, $ip);

        $email = mb_strtolower(trim($email));
        $code = $this->issueCode->handle($email, VerificationPurpose::PasswordRecovery);

        if ($user = $this->users->findActiveByEmail($email)) {
            Mail::to($user->email)->send(new VerificationCodeMail($code, $user->locale));
        }
    }

    public function resetPassword(string $email, string $code, string $password): void
    {
        $email = mb_strtolower(trim($email));

        $this->verifyCode->handle($email, VerificationPurpose::PasswordRecovery, $code);

        $user = $this->users->findActiveByEmail($email) ?? throw new ApiException(ErrorCode::CodeInvalid);

        DB::transaction(function () use ($user, $password): void {
            $this->users->updatePassword($user, $password);
            $this->revoke->forAccount($user);
        });

        Mail::to($user->email)->send(new PasswordChangedMail($user->locale));
    }
}
