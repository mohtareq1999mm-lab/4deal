<?php

namespace Modules\Identity\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Actions\IssueTokens;
use Modules\Identity\Actions\RecordLegalAcceptances;
use Modules\Identity\Actions\RevokeTokens;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Identity\Repositories\UserRepository;
use Modules\Identity\Support\TokenPair;
use Modules\Settings\Settings;

/**
 * Signs a visitor in with a Google ID token: finds the account by Google user id, links a matching
 * verified email, activates a pending account (its password is discarded, D21) or creates a new one.
 */
class GoogleSignInService
{
    public function __construct(
        private Settings $settings,
        private GoogleTokenVerifier $verifier,
        private UserRepository $users,
        private RecordLegalAcceptances $acceptances,
        private RevokeTokens $revoke,
        private IssueTokens $tokens,
    ) {}

    public function handle(string $idToken, bool $acceptedTerms, string $locale): TokenPair
    {
        if (! $this->settings->get('google_sign_in_enabled')) {
            throw new ApiException(ErrorCode::GoogleDisabled);
        }

        $google = $this->verifier->verify($idToken);

        if ($this->users->adminExistsWithEmail($google['email'])) {
            throw new ApiException(ErrorCode::Forbidden);
        }

        try {
            $user = DB::transaction(fn (): User => $this->resolve($google, $acceptedTerms, $locale));
        } catch (UniqueConstraintViolationException) {
            // A parallel first sign-in won the race; the retry finds its row.
            $user = DB::transaction(fn (): User => $this->resolve($google, $acceptedTerms, $locale));
        }

        if (! $user->isActive()) {
            throw new ApiException(ErrorCode::AccountSuspended);
        }

        return $this->tokens->handle('api', $user);
    }

    /**
     * @param  array{sub: string, email: string}  $google
     */
    private function resolve(array $google, bool $acceptedTerms, string $locale): User
    {
        if ($user = $this->users->findByGoogleSub($google['sub'])) {
            return $user;
        }

        $user = $this->users->findByEmail($google['email']);

        if ($user === null) {
            return $this->register($google, $acceptedTerms, $locale);
        }

        if ($user->google_sub !== null) {
            throw new ApiException(ErrorCode::GoogleTokenInvalid);
        }

        if ($user->status !== UserStatus::Pending) {
            return $this->users->update($user, ['google_sub' => $google['sub']]);
        }

        $this->users->update($user, [
            'google_sub' => $google['sub'],
            'password' => null,
            'status' => UserStatus::Active,
            'activated_at' => now(),
            'email_verified_at' => now(),
            'pending_expires_at' => null,
        ]);
        $this->revoke->forAccount($user);
        $this->acceptances->handle($user);

        return $user;
    }

    /**
     * @param  array{sub: string, email: string}  $google
     */
    private function register(array $google, bool $acceptedTerms, string $locale): User
    {
        if (! $this->settings->get('registrations_enabled')) {
            throw new ApiException(ErrorCode::RegistrationsDisabled);
        }

        if (! $acceptedTerms) {
            throw ValidationException::withMessages(['accepted_terms' => [__('validation.accepted', ['attribute' => 'accepted terms'])]]);
        }

        $user = $this->users->create([
            'email' => $google['email'],
            'google_sub' => $google['sub'],
            'status' => UserStatus::Active,
            'locale' => $locale,
            'activated_at' => now(),
            'email_verified_at' => now(),
        ]);
        $this->acceptances->handle($user);

        return $user;
    }
}
