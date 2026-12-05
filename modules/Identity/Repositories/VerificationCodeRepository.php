<?php

namespace Modules\Identity\Repositories;

use Modules\Identity\Enums\VerificationPurpose;
use Modules\Identity\Models\VerificationCode;

interface VerificationCodeRepository
{
    /**
     * The latest open (not used, not cancelled) code whose challenge id starts with $challengePrefix.
     * An expired code still counts, so the caller can answer "expired" instead of "invalid".
     */
    public function latestOpen(VerificationPurpose $purpose, string $challengePrefix): ?VerificationCode;
}
