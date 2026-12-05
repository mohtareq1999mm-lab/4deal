<?php

namespace Modules\Identity\Actions;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Enums\VerificationPurpose;
use Modules\Identity\Repositories\VerificationCodeRepository;

/**
 * Checks a code. Wrong guesses are counted; the third wrong guess burns the code.
 */
class VerifyVerificationCode
{
    public function __construct(private VerificationCodeRepository $codes) {}

    public function handle(string $email, VerificationPurpose $purpose, string $input, ?string $challengeId = null): void
    {
        $email = mb_strtolower(trim($email));
        $failure = null;

        DB::transaction(function () use ($email, $purpose, $input, $challengeId, &$failure): void {
            $code = $this->codes->lockLatestOpen($email, $purpose, $challengeId);

            $max = config('identity.codes.max_attempts');

            if (! $code) {
                $failure = ErrorCode::CodeInvalid;
            } elseif ($code->expires_at->isPast()) {
                $failure = ErrorCode::CodeExpired;
            } elseif ($code->attempts >= $max) {
                $failure = ErrorCode::CodeBurned;
            } elseif (hash_equals($code->code_hmac, IssueVerificationCode::hash($input))) {
                $this->codes->consume($code);
            } else {
                $this->codes->incrementAttempts($code);
                $failure = $code->attempts >= $max ? ErrorCode::CodeBurned : ErrorCode::CodeInvalid;
            }
        });

        if ($failure) {
            throw new ApiException($failure);
        }
    }
}
