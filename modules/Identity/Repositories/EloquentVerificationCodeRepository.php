<?php

namespace Modules\Identity\Repositories;

use Modules\Identity\Enums\VerificationPurpose;
use Modules\Identity\Models\VerificationCode;

class EloquentVerificationCodeRepository implements VerificationCodeRepository
{
    public function latestOpen(VerificationPurpose $purpose, string $challengePrefix): ?VerificationCode
    {
        return VerificationCode::where('purpose', $purpose)->where('challenge_id', 'like', $challengePrefix.'%')
            ->whereNull('consumed_at')->whereNull('cancelled_at')
            ->latest('id')->first();
    }
}
