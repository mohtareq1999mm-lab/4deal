<?php

namespace Modules\Identity\Actions;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\VerificationPurpose;
use Modules\Identity\Models\User;
use Modules\Identity\Support\TokenPair;

/**
 * The correct code activates the account, records both acceptances and signs the user in.
 */
class VerifyRegistration
{
    public function __construct(
        private VerifyVerificationCode $verify,
        private IssueTokens $tokens,
        private RecordLegalAcceptances $acceptances,
    ) {}

    public function handle(string $email, string $code): TokenPair
    {
        $email = mb_strtolower(trim($email));

        $user = User::where('email', $email)->where('status', UserStatus::Pending)
            ->where('pending_expires_at', '>', now())->first();

        if (! $user) {
            throw new ApiException(ErrorCode::CodeInvalid);
        }

        $this->verify->handle($email, VerificationPurpose::Registration, $code);

        DB::transaction(function () use ($user): void {
            $user->forceFill([
                'status' => UserStatus::Active,
                'activated_at' => now(),
                'email_verified_at' => now(),
                'pending_expires_at' => null,
            ])->save();

            $this->acceptances->handle($user);
        });

        return $this->tokens->handle('api', $user);
    }
}
