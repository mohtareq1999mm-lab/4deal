<?php

namespace Modules\Identity\Repositories;

use Illuminate\Database\Eloquent\Model;
use Modules\Identity\Enums\VerificationPurpose;
use Modules\Identity\Models\OneTimePassword;

class EloquentOneTimePasswordRepository implements OneTimePasswordRepository
{
    public function replace(Model $owner, VerificationPurpose $purpose, array $attributes): OneTimePassword
    {
        OneTimePassword::where('authenticatable_type', $owner->getMorphClass())
            ->where('authenticatable_id', $owner->getKey())
            ->where('purpose', $purpose)
            ->delete();

        /** @var OneTimePassword */
        return $owner->oneTimePasswords()->create(['purpose' => $purpose] + $attributes);
    }

    public function lockLatest(Model $owner, VerificationPurpose $purpose, ?string $challengeId): ?OneTimePassword
    {
        return OneTimePassword::where('authenticatable_type', $owner->getMorphClass())
            ->where('authenticatable_id', $owner->getKey())
            ->where('purpose', $purpose)
            ->when($challengeId, fn ($query) => $query->where('challenge_id', $challengeId))
            ->latest('id')->lockForUpdate()->first();
    }

    public function latest(Model $owner, VerificationPurpose $purpose): ?OneTimePassword
    {
        return OneTimePassword::where('authenticatable_type', $owner->getMorphClass())
            ->where('authenticatable_id', $owner->getKey())
            ->where('purpose', $purpose)
            ->latest('id')->first();
    }

    public function findByChallenge(string $challengeId, VerificationPurpose $purpose): ?OneTimePassword
    {
        return OneTimePassword::where('challenge_id', $challengeId)->where('purpose', $purpose)->first();
    }

    public function delete(OneTimePassword $code): void
    {
        $code->delete();
    }

    public function incrementAttempts(OneTimePassword $code): void
    {
        $code->increment('attempts');
    }

    public function deleteForOwners(string $ownerClass, array $ownerIds): void
    {
        OneTimePassword::where('authenticatable_type', (new $ownerClass)->getMorphClass())
            ->whereIn('authenticatable_id', $ownerIds)
            ->delete();
    }
}
