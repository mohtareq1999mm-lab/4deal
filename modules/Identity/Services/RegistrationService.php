<?php

namespace Modules\Identity\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Identity\Actions\IssueTokens;
use Modules\Identity\Actions\RecordLegalAcceptances;
use Modules\Identity\Actions\VerifyTurnstile;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\VerificationPurpose;
use Modules\Identity\Mail\VerificationCodeMail;
use Modules\Identity\Models\User;
use Modules\Identity\Repositories\OneTimePasswordRepository;
use Modules\Identity\Repositories\UserRepository;
use Modules\Identity\Support\TokenPair;
use Modules\Settings\Settings;

/**
 * Registration by email and mobile: a pending account with an emailed code, activation by that code, and the purge of
 * pending accounts that were never verified.
 */
class RegistrationService
{
    public function __construct(
        private UserRepository $users,
        private OneTimePasswordRepository $codes,
        private Settings $settings,
        private VerifyTurnstile $turnstile,
        private OneTimeCodeService $oneTimeCodes,
        private IssueTokens $tokens,
        private RecordLegalAcceptances $acceptances,
    ) {}

    /**
     * Creates a pending account, or updates the pending one with the same email, and emails a code.
     */
    public function register(string $email, string $mobile, string $password, string $locale, ?string $captchaToken, ?string $ip): User
    {
        if (! $this->settings->get('registrations_enabled')) {
            throw new ApiException(ErrorCode::RegistrationsDisabled);
        }

        $this->turnstile->handle($captchaToken, $ip);

        try {
            [$user, $code] = $this->persist($email, $mobile, $password, $locale, $ip);
        } catch (UniqueConstraintViolationException) {
            // A parallel request won the race; the retry sees its row and answers cleanly.
            try {
                [$user, $code] = $this->persist($email, $mobile, $password, $locale, $ip);
            } catch (UniqueConstraintViolationException) {
                throw $this->takenError($email);
            }
        }

        $this->mailCode($user, $code);

        return $user;
    }

    /**
     * The correct code activates the account, records both acceptances and signs the user in.
     */
    public function verifyEmail(string $email, string $code): TokenPair
    {
        $email = mb_strtolower(trim($email));

        $user = $this->users->findLivePendingByEmail($email);

        if (! $user) {
            throw new ApiException(ErrorCode::CodeInvalid);
        }

        $this->oneTimeCodes->verify($user, VerificationPurpose::Registration, $code);

        DB::transaction(function () use ($user): void {
            $this->users->update($user, [
                'status' => UserStatus::Active,
                'activated_at' => now(),
                'email_verified_at' => now(),
                'pending_expires_at' => null,
            ]);

            $this->acceptances->handle($user);
        });

        return $this->tokens->handle('api', $user);
    }

    /**
     * Sends a new registration code to a pending account. Unknown emails get the same silent answer.
     */
    public function resendCode(string $email, ?string $ip): void
    {
        $email = mb_strtolower(trim($email));

        $user = $this->users->findLivePendingByEmail($email);

        if ($user) {
            $this->mailCode($user, $this->issueCode($user, $ip));
        }
    }

    /**
     * Deletes pending accounts past their 48 hours with their codes, which frees their email and mobile number.
     * Safe to run twice.
     */
    public function purgeExpiredPending(): void
    {
        $this->users->chunkExpiredPending(500, function (Collection $users): void {
            $this->codes->deleteForOwners(User::class, $users->modelKeys());
            $this->users->deleteMany($users->modelKeys());
        });
    }

    /**
     * @return array{0: User, 1: string}
     */
    private function persist(string $email, string $mobile, string $password, string $locale, ?string $ip): array
    {
        return DB::transaction(function () use ($email, $mobile, $password, $locale, $ip): array {
            $this->users->deleteExpiredPendingUsing($email, $mobile);

            $user = $this->users->findByEmail($email);

            if ($user && $user->status !== UserStatus::Pending) {
                throw new ApiException(ErrorCode::EmailTaken, ['email' => [ErrorCode::EmailTaken->message()]]);
            }

            if ($this->users->mobileTaken($mobile, $user?->id)) {
                throw new ApiException(ErrorCode::MobileTaken, ['mobile' => [ErrorCode::MobileTaken->message()]]);
            }

            $details = ['mobile' => $mobile, 'password' => $password, 'locale' => $locale];
            $user = $user
                ? $this->users->update($user, $details)
                : $this->users->create($details + [
                    'email' => $email,
                    'status' => UserStatus::Pending,
                    'pending_expires_at' => now()->addHours(config('identity.registration.pending_hours')),
                ]);

            return [$user, $this->issueCode($user, $ip)];
        });
    }

    /**
     * Registration code emails: at most 10 per hour per IP, on top of the per-email limits.
     */
    private function issueCode(User $user, ?string $ip): string
    {
        $key = 'registration-code-ip:'.$ip;

        if (RateLimiter::tooManyAttempts($key, config('identity.registration.ip_max_per_hour'))) {
            throw new ApiException(ErrorCode::TooManyAttempts, meta: ['retry_after' => RateLimiter::availableIn($key)]);
        }

        $code = $this->oneTimeCodes->issue($user, $user->email, VerificationPurpose::Registration);
        RateLimiter::hit($key, 3600);

        return $code;
    }

    private function mailCode(User $user, string $code): void
    {
        Mail::to($user->email)->send(new VerificationCodeMail($code, $user->locale));
    }

    private function takenError(string $email): ApiException
    {
        $code = $this->users->emailTaken($email) ? ErrorCode::EmailTaken : ErrorCode::MobileTaken;

        return new ApiException($code, [($code === ErrorCode::EmailTaken ? 'email' : 'mobile') => [$code->message()]]);
    }
}
