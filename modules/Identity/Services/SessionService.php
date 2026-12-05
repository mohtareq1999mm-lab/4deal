<?php

namespace Modules\Identity\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Identity\Actions\IssueTokens;
use Modules\Identity\Actions\RevokeTokens;
use Modules\Identity\Contracts\SessionAccount;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Repositories\RefreshTokenRepository;
use Modules\Identity\Repositories\UserRepository;
use Modules\Identity\Support\MobileNumber;
use Modules\Identity\Support\TokenPair;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

/**
 * Sessions of both guards: user sign-in, refresh-token rotation and sign-out.
 */
class SessionService
{
    public function __construct(
        private UserRepository $users,
        private RefreshTokenRepository $refreshTokens,
        private IssueTokens $tokens,
        private RevokeTokens $revoke,
    ) {}

    /**
     * User sign-in by email or mobile. Wrong attempts are limited per account and per IP.
     * Only the Google-only message (D20) and, after the correct password, the suspended message differ.
     */
    public function signIn(string $login, string $password, ?string $ip): TokenPair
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

        $user = $isEmail ? $this->users->findByEmail($identifier) : $this->users->findByMobile($identifier);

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

    /**
     * Swaps a refresh token for a new pair. The old token keeps working for the grace
     * period (two open tabs); reuse after that revokes the whole family.
     */
    public function refresh(string $guard, ?string $plainToken): TokenPair
    {
        if ($plainToken === null || $plainToken === '') {
            throw new ApiException(ErrorCode::Unauthenticated);
        }

        $failure = null;
        $pair = DB::transaction(function () use ($guard, $plainToken, &$failure): ?TokenPair {
            $row = $this->refreshTokens->findForUpdate($plainToken);
            $model = config('auth.providers.'.config("auth.guards.$guard.provider").'.model');

            if (! $row || $row->revoked_at) {
                $failure = ErrorCode::Unauthenticated;
            } elseif ($row->subject_type !== (new $model)->getMorphClass()) {
                $failure = ErrorCode::WrongGuard;
            } elseif ($row->expires_at->isPast()) {
                $failure = ErrorCode::TokenExpired;
            } elseif ($row->replaced_at && $row->replaced_at->diffInSeconds(now(), true) > config('identity.refresh.grace_seconds')) {
                $this->refreshTokens->revokeFamily($row->family_id);
                $failure = ErrorCode::RefreshReused;
            } else {
                $account = $this->refreshTokens->findAccount($model, $row->subject_id);

                if (! $account instanceof SessionAccount || ! $account instanceof JWTSubject || ! $account->isActive()) {
                    $failure = ErrorCode::Unauthenticated;

                    return null;
                }

                $this->refreshTokens->markReplaced($row);

                $session = config("identity.sessions.$guard");

                return $this->tokens->handle(
                    $guard,
                    $account,
                    $row->family_id,
                    $session['sliding'] ? now()->addDays($session['days']) : $row->expires_at,
                );
            }

            return null;
        });

        if (! $pair) {
            throw new ApiException($failure);
        }

        return $pair;
    }

    /**
     * Ends the session that owns the refresh token, and every session of the account when $allDevices is set.
     */
    public function signOut(?string $plainToken, bool $allDevices, ?Model $account): void
    {
        if (is_string($plainToken) && $plainToken !== '') {
            $this->revoke->forToken($plainToken);
        }

        if ($allDevices && $account) {
            $this->revoke->forAccount($account);
        }
    }
}
