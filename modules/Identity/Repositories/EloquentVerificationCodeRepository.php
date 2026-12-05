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

    public function lockLatestOpen(string $email, VerificationPurpose $purpose, ?string $challengeId): ?VerificationCode
    {
        return VerificationCode::where('email', $email)->where('purpose', $purpose)
            ->whereNull('consumed_at')->whereNull('cancelled_at')
            ->when($challengeId, fn ($query) => $query->where('challenge_id', $challengeId))
            ->latest('id')->lockForUpdate()->first();
    }

    public function findByChallenge(string $challengeId, VerificationPurpose $purpose): ?VerificationCode
    {
        return VerificationCode::where('challenge_id', $challengeId)->where('purpose', $purpose)->first();
    }

    public function cancelOpen(string $email, VerificationPurpose $purpose): void
    {
        VerificationCode::where('email', $email)->where('purpose', $purpose)
            ->whereNull('consumed_at')->whereNull('cancelled_at')
            ->update(['cancelled_at' => now()]);
    }

    public function create(array $attributes): VerificationCode
    {
        return VerificationCode::create($attributes);
    }

    public function consume(VerificationCode $code): void
    {
        $code->update(['consumed_at' => now()]);
    }

    public function incrementAttempts(VerificationCode $code): void
    {
        $code->increment('attempts');
    }

    public function deleteRegistrationCodesFor(array $emails): void
    {
        VerificationCode::whereIn('email', $emails)->where('purpose', VerificationPurpose::Registration)->delete();
    }
}
