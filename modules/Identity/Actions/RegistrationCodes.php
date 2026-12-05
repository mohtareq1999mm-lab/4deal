<?php

namespace Modules\Identity\Actions;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Identity\Enums\VerificationPurpose;
use Modules\Identity\Mail\VerificationCodeMail;
use Modules\Identity\Models\User;

/**
 * Registration code emails: at most 10 per hour per IP, on top of the per-email limits.
 */
class RegistrationCodes
{
    public function __construct(private IssueVerificationCode $codes) {}

    public function issue(string $email, ?string $ip): string
    {
        $key = 'registration-code-ip:'.$ip;
        $max = config('identity.registration.ip_max_per_hour');

        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw new ApiException(ErrorCode::TooManyAttempts, meta: ['retry_after' => RateLimiter::availableIn($key)]);
        }

        $code = $this->codes->handle($email, VerificationPurpose::Registration);
        RateLimiter::hit($key, 3600);

        return $code;
    }

    public function mail(User $user, string $code): void
    {
        Mail::to($user->email)->send(new VerificationCodeMail($code, $user->locale));
    }
}
