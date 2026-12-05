<?php

namespace Modules\Identity\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Identity\Models\User;

/**
 * An Admin freed the user's mobile number. $mobile is the number that was released.
 * Later epics (ads) listen to it.
 */
class MobileReleased
{
    use Dispatchable;

    public function __construct(public User $user, public string $mobile) {}
}
