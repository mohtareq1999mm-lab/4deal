<?php

namespace Modules\Identity\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Identity\Enums\VerificationPurpose;
use Modules\Identity\Models\OneTimePassword;
use Modules\Identity\Repositories\OneTimePasswordRepository;
use Spatie\OneTimePasswords\Support\PasswordGenerators\OneTimePasswordGenerator;

/**
 * One-time codes for every purpose, stored through spatie/laravel-one-time-passwords (ADR 0009).
 * The package makes the code, the table and the expiry. The purpose, the 3-guess burn, the send limits
 * and the hashing are ours, because the package has none of them.
 */
class OneTimeCodeService
{
    public function __construct(
        private OneTimePasswordRepository $codes,
        private OneTimePasswordGenerator $generator,
    ) {}

    /**
     * Makes a code for the owner and returns the plain code to send. A new code cancels the old one of the same purpose.
     * Without an owner (an email with no account) the send limits still apply but nothing is stored.
     *
     * @param  (Model&Authenticatable)|null  $owner
     */
    public function issue(?Model $owner, string $email, VerificationPurpose $purpose, ?string $challengeId = null): string
    {
        $email = mb_strtolower(trim($email));
        $key = "code-send:{$purpose->value}:".sha1($email);
        $rules = config('identity.codes');

        foreach ([["$key:min", 1], ["$key:hour", $rules['max_per_hour']]] as [$limit, $max]) {
            if (RateLimiter::tooManyAttempts($limit, $max)) {
                throw new ApiException(ErrorCode::TooManyAttempts, meta: ['retry_after' => RateLimiter::availableIn($limit)]);
            }
        }

        RateLimiter::hit("$key:min", $rules['resend_seconds']);
        RateLimiter::hit("$key:hour", 3600);

        $code = $this->generator->numberOfCharacters($rules['length'])->generate();

        if ($owner) {
            $this->codes->replace($owner, $purpose, [
                'password' => OneTimePassword::hash($code),
                'email' => $email,
                'challenge_id' => $challengeId,
                'expires_at' => now()->addMinutes($rules['ttl_minutes']),
            ]);
        }

        return $code;
    }

    /**
     * Checks a code. Wrong guesses are counted; the third wrong guess burns the code. A right code is used up.
     *
     * @param  Model&Authenticatable  $owner
     */
    public function verify(Model $owner, VerificationPurpose $purpose, string $input, ?string $challengeId = null): void
    {
        $this->verifyUsing($owner, $purpose, $challengeId, fn (OneTimePassword $code): bool => hash_equals($code->password, OneTimePassword::hash($input)));
    }

    /**
     * Same expiry, burn and 3-guess rules as verify(), but the guess is judged by $matches (a Admin backup code,
     * for example) and a wrong one raises $wrong.
     *
     * @param  Model&Authenticatable  $owner
     * @param  Closure(OneTimePassword): bool  $matches
     */
    public function verifyUsing(Model $owner, VerificationPurpose $purpose, ?string $challengeId, Closure $matches, ErrorCode $wrong = ErrorCode::CodeInvalid): void
    {
        $failure = null;

        DB::transaction(function () use ($owner, $purpose, $challengeId, $matches, $wrong, &$failure): void {
            $code = $this->codes->lockLatest($owner, $purpose, $challengeId);

            $max = config('identity.codes.max_attempts');

            if (! $code) {
                $failure = ErrorCode::CodeInvalid;
            } elseif ($code->isExpired()) {
                $failure = ErrorCode::CodeExpired;
            } elseif ($code->attempts >= $max) {
                $failure = ErrorCode::CodeBurned;
            } elseif ($matches($code)) {
                $this->codes->delete($code);
            } else {
                $this->codes->incrementAttempts($code);
                $failure = $code->attempts >= $max ? ErrorCode::CodeBurned : $wrong;
            }
        });

        if ($failure) {
            throw new ApiException($failure);
        }
    }

    /**
     * The owner's open code of this purpose, or null.
     *
     * @param  Model&Authenticatable  $owner
     */
    public function latest(Model $owner, VerificationPurpose $purpose): ?OneTimePassword
    {
        return $this->codes->latest($owner, $purpose);
    }

    public function findByChallenge(string $challengeId, VerificationPurpose $purpose): ?OneTimePassword
    {
        return $this->codes->findByChallenge($challengeId, $purpose);
    }
}
