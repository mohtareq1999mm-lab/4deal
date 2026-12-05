<?php

namespace Modules\Admin\Actions;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Modules\Admin\Enums\AdminStatus;
use Modules\Admin\Mail\AdminInvitationMail;
use Modules\Admin\Models\Admin;
use Modules\Identity\Actions\IssueVerificationCode;
use Modules\Identity\Enums\VerificationPurpose;

/**
 * Issues and emails an invitation code (D22). The invitation id is the encrypted Admin id;
 * it only works while the Admin is still invited, so it is single use.
 */
class SendInvitationCode
{
    public function __construct(private IssueVerificationCode $codes) {}

    public function handle(Admin $admin): void
    {
        $code = $this->codes->handle($admin->email, VerificationPurpose::AdminInvitation);

        Mail::to($admin->email)->send(new AdminInvitationMail(Crypt::encryptString((string) $admin->id), $code));
    }

    public function resolve(string $invitation): Admin
    {
        try {
            $admin = Admin::find((int) Crypt::decryptString($invitation));
        } catch (DecryptException) {
            $admin = null;
        }

        if (! $admin || $admin->status !== AdminStatus::Invited) {
            throw new ApiException(ErrorCode::ChallengeInvalid);
        }

        return $admin;
    }
}
