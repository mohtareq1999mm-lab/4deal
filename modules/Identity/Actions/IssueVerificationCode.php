<?php

namespace Modules\Identity\Actions;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Identity\Enums\VerificationPurpose;
use Modules\Identity\Models\VerificationCode;

/**
 * Creates a one-time code for any purpose and returns the plain code to send.
 * Only an HMAC is stored. A new code cancels the old one.
 */
class IssueVerificationCode
{
    public static function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    public function handle(string $email, VerificationPurpose $purpose, ?string $challengeId = null): string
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

        VerificationCode::where('email', $email)->where('purpose', $purpose)
            ->whereNull('consumed_at')->whereNull('cancelled_at')
            ->update(['cancelled_at' => now()]);

        $code = str_pad((string) random_int(0, 10 ** $rules['length'] - 1), $rules['length'], '0', STR_PAD_LEFT);

        VerificationCode::create([
            'email' => $email,
            'purpose' => $purpose,
            'challenge_id' => $challengeId,
            'code_hmac' => self::hash($code),
            'expires_at' => now()->addMinutes($rules['ttl_minutes']),
        ]);

        return $code;
    }
}
