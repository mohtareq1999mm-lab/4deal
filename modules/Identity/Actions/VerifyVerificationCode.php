<?php

namespace Modules\Identity\Actions;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Enums\VerificationPurpose;
use Modules\Identity\Models\VerificationCode;

/**
 * Checks a code. Wrong guesses are counted; the third wrong guess burns the code.
 */
class VerifyVerificationCode
{
    public function handle(string $email, VerificationPurpose $purpose, string $input, ?string $challengeId = null): void
    {
        $email = mb_strtolower(trim($email));
        $failure = null;

        DB::transaction(function () use ($email, $purpose, $input, $challengeId, &$failure): void {
            $code = VerificationCode::where('email', $email)->where('purpose', $purpose)
                ->whereNull('consumed_at')->whereNull('cancelled_at')
                ->when($challengeId, fn ($query) => $query->where('challenge_id', $challengeId))
                ->latest('id')->lockForUpdate()->first();

            $max = config('identity.codes.max_attempts');

            if (! $code) {
                $failure = ErrorCode::CodeInvalid;
            } elseif ($code->expires_at->isPast()) {
                $failure = ErrorCode::CodeExpired;
            } elseif ($code->attempts >= $max) {
                $failure = ErrorCode::CodeBurned;
            } elseif (hash_equals($code->code_hmac, IssueVerificationCode::hash($input))) {
                $code->update(['consumed_at' => now()]);
            } else {
                $code->increment('attempts');
                $failure = $code->attempts >= $max ? ErrorCode::CodeBurned : ErrorCode::CodeInvalid;
            }
        });

        if ($failure) {
            throw new ApiException($failure);
        }
    }
}
