<?php

namespace Modules\Identity\Actions;

use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;

/**
 * Sends a new registration code to a pending account. Unknown emails get the same silent answer.
 */
class ResendRegistrationCode
{
    public function __construct(private RegistrationCodes $codes) {}

    public function handle(string $email, ?string $ip): void
    {
        $email = mb_strtolower(trim($email));

        $user = User::where('email', $email)->where('status', UserStatus::Pending)
            ->where('pending_expires_at', '>', now())->first();

        if ($user) {
            $this->codes->mail($user, $this->codes->issue($email, $ip));
        }
    }
}
