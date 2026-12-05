<?php

namespace Modules\Identity\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Identity\Services\RegistrationService;

/**
 * Deletes pending accounts past their 48 hours, which frees their email and mobile number.
 * Safe to run twice.
 */
class PurgeExpiredPendingUsers implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;

    public function handle(RegistrationService $registration): void
    {
        $registration->purgeExpiredPending();
    }
}
