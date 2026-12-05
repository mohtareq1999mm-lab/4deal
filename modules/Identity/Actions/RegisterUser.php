<?php

namespace Modules\Identity\Actions;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Settings\Settings;

/**
 * Creates a pending account, or updates the pending one with the same email, and emails a code.
 */
class RegisterUser
{
    public function __construct(
        private Settings $settings,
        private VerifyTurnstile $turnstile,
        private RegistrationCodes $codes,
    ) {}

    public function handle(string $email, string $mobile, string $password, string $locale, ?string $captchaToken, ?string $ip): User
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

        $this->codes->mail($user, $code);

        return $user;
    }

    /**
     * @return array{0: User, 1: string}
     */
    private function persist(string $email, string $mobile, string $password, string $locale, ?string $ip): array
    {
        return DB::transaction(function () use ($email, $mobile, $password, $locale, $ip): array {
            // Delete by id: a range delete would take gap locks and make parallel registrations deadlock.
            $expired = User::where('status', UserStatus::Pending)->where('pending_expires_at', '<', now())
                ->where(fn ($query) => $query->where('email', $email)->orWhere('mobile', $mobile))
                ->pluck('id');
            User::whereKey($expired)->delete();

            $user = User::where('email', $email)->first();

            if ($user && $user->status !== UserStatus::Pending) {
                throw new ApiException(ErrorCode::EmailTaken, ['email' => [ErrorCode::EmailTaken->message()]]);
            }

            if (User::where('mobile', $mobile)->when($user, fn ($query) => $query->whereKeyNot($user->id))->exists()) {
                throw new ApiException(ErrorCode::MobileTaken, ['mobile' => [ErrorCode::MobileTaken->message()]]);
            }

            $user ??= (new User)->forceFill([
                'email' => $email,
                'status' => UserStatus::Pending,
                'pending_expires_at' => now()->addHours(config('identity.registration.pending_hours')),
            ]);
            $user->forceFill(['mobile' => $mobile, 'password' => $password, 'locale' => $locale])->save();

            return [$user, $this->codes->issue($email, $ip)];
        });
    }

    private function takenError(string $email): ApiException
    {
        $code = User::where('email', $email)->exists() ? ErrorCode::EmailTaken : ErrorCode::MobileTaken;

        return new ApiException($code, [($code === ErrorCode::EmailTaken ? 'email' : 'mobile') => [$code->message()]]);
    }
}
