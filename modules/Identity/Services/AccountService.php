<?php

namespace Modules\Identity\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Modules\Identity\Enums\VerificationPurpose;
use Modules\Identity\Mail\AccountNoticeMail;
use Modules\Identity\Mail\PasswordChangedMail;
use Modules\Identity\Mail\VerificationCodeMail;
use Modules\Identity\Models\User;
use Modules\Identity\Repositories\RefreshTokenRepository;
use Modules\Identity\Repositories\UserRepository;
use Modules\Locations\Services\LocationRules;

/**
 * A signed-in user changes password, email, mobile number and language.
 */
class AccountService
{
    public function __construct(
        private UserRepository $users,
        private RefreshTokenRepository $refreshTokens,
        private OneTimeCodeService $oneTimeCodes,
        private LocationRules $locationRules,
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

        $code = $this->oneTimeCodes->issue($user, $newEmail, VerificationPurpose::EmailChange);

        Mail::to($newEmail)->send(new VerificationCodeMail($code, $user->locale));
    }

    /**
     * Applies the email change when the code is right, then emails a notice to the old address.
     */
    public function confirmEmailChange(User $user, string $code): User
    {
        $open = $this->oneTimeCodes->latest($user, VerificationPurpose::EmailChange)
            ?? throw new ApiException(ErrorCode::CodeInvalid);
        $newEmail = (string) $open->email;

        $this->oneTimeCodes->verify($user, VerificationPurpose::EmailChange, $code);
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

    /**
     * Sets or clears (null) the account's area. A new area must be a visible area; keeping the current one
     * is always allowed, even after an Admin hid it.
     */
    public function changeArea(User $user, ?int $areaId): User
    {
        if ($areaId !== null && $areaId !== $user->area_id) {
            $this->locationRules->assertArea($areaId);
        }

        return $this->users->update($user, ['area_id' => $areaId]);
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
