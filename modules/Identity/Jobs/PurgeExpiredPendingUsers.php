<?php

namespace Modules\Identity\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Collection;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\VerificationPurpose;
use Modules\Identity\Models\User;
use Modules\Identity\Models\VerificationCode;

/**
 * Deletes pending accounts past their 48 hours, which frees their email and mobile number.
 * Safe to run twice.
 */
class PurgeExpiredPendingUsers implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;

    public function handle(): void
    {
        User::where('status', UserStatus::Pending)->where('pending_expires_at', '<', now())
            ->chunkById(500, function (Collection $users): void {
                VerificationCode::whereIn('email', $users->pluck('email'))
                    ->where('purpose', VerificationPurpose::Registration)->delete();
                User::whereKey($users->modelKeys())->delete();
            });
    }
}
