<?php

namespace Modules\Identity\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Modules\Identity\Actions\IssueVerificationCode;
use Modules\Identity\Actions\VerifyVerificationCode;
use Modules\Identity\Enums\VerificationPurpose;
use Modules\Identity\Mail\AccountNoticeMail;
use Modules\Identity\Mail\PasswordChangedMail;
use Modules\Identity\Mail\VerificationCodeMail;
use Modules\Identity\Models\User;
use Modules\Identity\Repositories\RefreshTokenRepository;
use Modules\Identity\Repositories\UserRepository;
use Modules\Identity\Repositories\VerificationCodeRepository;

/**
 * A signed-in user changes password, email, mobile number and language.
 */
class AccountService
{
    public function __construct(
        private UserRepository $users,
        private RefreshTokenRepository $refreshTokens,
        private VerificationCodeRepository $codes,
        private IssueVerificationCode $issueCode,
        private VerifyVerificationCode $verifyCode,
    ) {}

    /**
     * Needs the current password (a Google-only account has none and uses Forgot password).
     * Other sessions are signed out and a notice is emailed. $currentRefreshToken keeps this session.
     */
    public function changePassword(User $user, string $currentPassword, string $newPassword, ?string $currentRefreshToken): void
    {
        if (! is_string($user->password) || ! Hash::check($currentPassword, $user->password)) {
            throw new ApiException(ErrorCode::CurrentPasswordWrong, ['current_password' => [ErrorCode::CurrentPasswordWrong->message()]]);
        }

        $this->users->updatePassword($user, $newPassword);
        $this->refreshTokens->revokeOtherSessions($user, $currentRefreshToken);

        Mail::to($user->email)->send(new PasswordChangedMail($user->locale));
    }

    /**
     * Sends a code to the new email. The email changes only in confirmEmailChange.
     */
    public function requestEmailChange(User $user, string $newEmail): void
    {
        $this->assertEmailFree($newEmail);

        $code = $this->issueCode->handle($newEmail, VerificationPurpose::EmailChange, $this->challengePrefix($user).Str::uuid());

        Mail::to($newEmail)->send(new VerificationCodeMail($code, $user->locale));
    }

    /**
     * Applies the email change when the code is right, then emails a notice to the old address.
     */
    public function confirmEmailChange(User $user, string $code): User
    {
        $open = $this->codes->latestOpen(VerificationPurpose::EmailChange, $this->challengePrefix($user))
            ?? throw new ApiException(ErrorCode::CodeInvalid);
        $newEmail = $open->email;

        $this->verifyCode->handle($newEmail, VerificationPurpose::EmailChange, $code, $open->challenge_id);
        $this->assertEmailFree($newEmail);

        $oldEmail = $user->email;

        try {
            $this->users->update($user, ['email' => $newEmail]);
        } catch (UniqueConstraintViolationException) {
            throw $this->emailTaken();
        }

        Mail::to($oldEmail)->send(new AccountNoticeMail('email_changed', $user->locale));

        return $user;
    }

    /**
     * Same rules as registration. The number is not verified.
     */
    public function changeMobile(User $user, string $mobile): User
    {
        try {
            if ($this->users->mobileTaken($mobile, $user->getKey())) {
                throw new ApiException(ErrorCode::MobileTaken, ['mobile' => [ErrorCode::MobileTaken->message()]]);
            }

            return $this->users->update($user, ['mobile' => $mobile]);
        } catch (UniqueConstraintViolationException) {
            throw new ApiException(ErrorCode::MobileTaken, ['mobile' => [ErrorCode::MobileTaken->message()]]);
        }
    }

    public function changeLanguage(User $user, string $locale): User
    {
        return $this->users->update($user, ['locale' => $locale]);
    }

    /** The challenge id column is unique per code, so it holds the user id plus a random part. */
    private function challengePrefix(User $user): string
    {
        return 'user-'.$user->getKey().':';
    }

    private function assertEmailFree(string $email): void
    {
        if ($this->users->emailTaken($email)) {
            throw $this->emailTaken();
        }
    }

    private function emailTaken(): ApiException
    {
        return new ApiException(ErrorCode::EmailTaken, ['email' => [ErrorCode::EmailTaken->message()]]);
    }
}
