<?php

namespace Modules\Identity\Actions;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Cloudflare Turnstile check. Fails closed: a missing token, an outage or a bad answer all refuse.
 */
class VerifyTurnstile
{
    public function handle(?string $token, ?string $ip): void
    {
        try {
            $passed = $token
                && Http::asForm()->timeout(5)->post(config('services.turnstile.url'), [
                    'secret' => config('services.turnstile.secret'),
                    'response' => $token,
                    'remoteip' => $ip,
                ])->json('success') === true;
        } catch (ConnectionException) {
            $passed = false;
        }

        if (! $passed) {
            throw new ApiException(ErrorCode::CaptchaFailed);
        }
    }
}
