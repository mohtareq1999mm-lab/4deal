<?php

namespace App\Support\Http;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The one place that turns a full rate-limit bucket into auth.too_many_attempts with `retry_after`.
 */
class Throttle
{
    /**
     * Throws when any bucket is full. The first full bucket decides `retry_after`.
     *
     * @param  array<string, int>  $limits  Bucket key => the number of hits that fills it.
     */
    public static function assertNotLocked(array $limits): void
    {
        foreach ($limits as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw new ApiException(ErrorCode::TooManyAttempts, meta: ['retry_after' => RateLimiter::availableIn($key)]);
            }
        }
    }
}
