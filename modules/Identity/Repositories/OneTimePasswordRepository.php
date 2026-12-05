<?php

namespace Modules\Identity\Repositories;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Modules\Identity\Enums\VerificationPurpose;
use Modules\Identity\Models\OneTimePassword;

interface OneTimePasswordRepository
{
    /**
     * Cancels the owner's codes of this purpose and stores the new one.
     *
     * @param  Model&Authenticatable  $owner
     * @param  array<string, mixed>  $attributes  password (the HMAC), email, challenge_id, expires_at
     */
    public function replace(Model $owner, VerificationPurpose $purpose, array $attributes): OneTimePassword;

    /**
     * The owner's latest code of this purpose, optionally of one challenge. Locks the row for the rest of the transaction.
     * An expired code still counts, so the caller can answer "expired" instead of "invalid".
     *
     * @param  Model&Authenticatable  $owner
     */
    public function lockLatest(Model $owner, VerificationPurpose $purpose, ?string $challengeId): ?OneTimePassword;

    /**
     * The owner's latest code of this purpose, without locking.
     *
     * @param  Model&Authenticatable  $owner
     */
    public function latest(Model $owner, VerificationPurpose $purpose): ?OneTimePassword;

    public function findByChallenge(string $challengeId, VerificationPurpose $purpose): ?OneTimePassword;

    public function delete(OneTimePassword $code): void;

    public function incrementAttempts(OneTimePassword $code): void;

    /**
     * @param  class-string<Model>  $ownerClass
     * @param  array<int, int>  $ownerIds
     */
    public function deleteForOwners(string $ownerClass, array $ownerIds): void;
}
