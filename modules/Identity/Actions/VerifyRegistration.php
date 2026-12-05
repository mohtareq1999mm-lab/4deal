<?php

namespace Modules\Identity\Actions;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\VerificationPurpose;
use Modules\Identity\Models\User;
use Modules\Identity\Support\TokenPair;
use Modules\Settings\Models\LegalAcceptance;
use Modules\Settings\Models\LegalDocument;

/**
 * The correct code activates the account, records both acceptances and signs the user in.
 */
class VerifyRegistration
{
    public function __construct(
        private VerifyVerificationCode $verify,
        private IssueTokens $tokens,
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

            foreach (LegalDocument::all() as $document) {
                $version = $document->versions()->where('status', 'published')->orderByDesc('number')->first();

                if ($version) {
                    LegalAcceptance::firstOrCreate(
                        ['user_id' => $user->id, 'legal_document_version_id' => $version->id],
                        ['legal_document_id' => $document->id, 'accepted_at' => now(), 'language' => $user->locale],
                    );
                }
            }
        });

        return $this->tokens->handle('api', $user);
    }
}
