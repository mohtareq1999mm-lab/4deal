<?php

namespace Modules\Identity\Actions;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\SessionAccount;
use Modules\Identity\Models\RefreshToken;
use Modules\Identity\Support\TokenPair;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

/**
 * Swaps a refresh token for a new pair. The old token keeps working for the grace
 * period (two open tabs); reuse after that revokes the whole family.
 */
class RotateRefreshToken
{
    public function __construct(private IssueTokens $issueTokens) {}

    public function handle(string $guard, string $plainToken): TokenPair
    {
        $failure = null;
        $pair = DB::transaction(function () use ($guard, $plainToken, &$failure): ?TokenPair {
            $row = RefreshToken::where('token_hash', IssueTokens::hash($plainToken))->lockForUpdate()->first();
            $model = config('auth.providers.'.config("auth.guards.$guard.provider").'.model');

            if (! $row || $row->revoked_at) {
                $failure = ErrorCode::Unauthenticated;
            } elseif ($row->subject_type !== (new $model)->getMorphClass()) {
                $failure = ErrorCode::WrongGuard;
            } elseif ($row->expires_at->isPast()) {
                $failure = ErrorCode::TokenExpired;
            } elseif ($row->replaced_at && $row->replaced_at->diffInSeconds(now(), true) > config('identity.refresh.grace_seconds')) {
                RefreshToken::where('family_id', $row->family_id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
                $failure = ErrorCode::RefreshReused;
            } else {
                $account = $model::find($row->subject_id);

                if (! $account instanceof SessionAccount || ! $account instanceof Model || ! $account instanceof JWTSubject || ! $account->isActive()) {
                    $failure = ErrorCode::Unauthenticated;

                    return null;
                }

                $row->replaced_at ??= now();
                $row->save();

                $session = config("identity.sessions.$guard");

                return $this->issueTokens->handle(
                    $guard,
                    $account,
                    $row->family_id,
                    $session['sliding'] ? now()->addDays($session['days']) : $row->expires_at,
                );
            }

            return null;
        });

        if (! $pair) {
            throw new ApiException($failure);
        }

        return $pair;
    }
}
