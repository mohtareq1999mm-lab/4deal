<?php

namespace Modules\Identity\Actions;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Identity\Support\MobileNumber;
use Modules\Identity\Support\TokenPair;

/**
 * User sign-in by email or mobile. Wrong attempts are limited per account and per IP.
 * Only the Google-only message (D20) and, after the correct password, the suspended message differ.
 */
class SignInUser
{
    public function __construct(private IssueTokens $tokens) {}

    public function handle(string $login, string $password, ?string $ip): TokenPair
    {
        $isEmail = str_contains($login, '@');
        $identifier = $isEmail ? mb_strtolower(trim($login)) : (MobileNumber::normalize(trim($login)) ?? trim($login));
        $rules = config('identity.sign_in');
        $accountKey = 'user-sign-in:'.sha1($identifier);
        $ipKey = 'user-sign-in-ip:'.$ip;
        $lockSeconds = $rules['lock_minutes'] * 60;

        foreach ([[$accountKey, $rules['max_wrong_passwords']], [$ipKey, $rules['ip_max_wrong_passwords']]] as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw new ApiException(ErrorCode::TooManyAttempts, meta: ['retry_after' => RateLimiter::availableIn($key)]);
            }
        }

        $user = User::where($isEmail ? 'email' : 'mobile', $identifier)->first();

        if ($user && $user->password === null) {
            throw new ApiException(ErrorCode::GoogleOnlyAccount);
        }

        if (! $user || ! Hash::check($password, $user->password) || $user->status === UserStatus::Pending) {
            RateLimiter::hit($accountKey, $lockSeconds);
            RateLimiter::hit($ipKey, $lockSeconds);

            throw new ApiException(ErrorCode::InvalidCredentials);
        }

        if (! $user->isActive()) {
            throw new ApiException(ErrorCode::AccountSuspended);
        }

        RateLimiter::clear($accountKey);

        return $this->tokens->handle('api', $user);
    }
}
