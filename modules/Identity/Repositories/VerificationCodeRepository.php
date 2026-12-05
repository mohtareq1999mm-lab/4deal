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

    /**
     * The latest open code of an email and purpose, optionally of one challenge. Locks the row for the rest of the transaction.
     */
    public function lockLatestOpen(string $email, VerificationPurpose $purpose, ?string $challengeId): ?VerificationCode;

    public function findByChallenge(string $challengeId, VerificationPurpose $purpose): ?VerificationCode;

    public function cancelOpen(string $email, VerificationPurpose $purpose): void;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): VerificationCode;

    public function consume(VerificationCode $code): void;

    public function incrementAttempts(VerificationCode $code): void;

    /**
     * @param  array<int, string>  $emails
     */
    public function deleteRegistrationCodesFor(array $emails): void;
}
