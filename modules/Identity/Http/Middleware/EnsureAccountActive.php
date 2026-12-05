<?php

namespace Modules\Identity\Http\Middleware;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Identity\Contracts\SessionAccount;
use Modules\Identity\Support\AccountState;
use PHPOpenSourceSaver\JWTAuth\JWTAuth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs after auth:<guard>. Accepts a token only when the account is active and the
 * token was issued (iat, whole seconds) at or after tokens_valid_after.
 */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next, string $guard): Response
    {
        $auth = Auth::guard($guard);
        $account = $auth->user();

        if (! $account instanceof SessionAccount) {
            throw new ApiException(ErrorCode::Unauthenticated);
        }

        $state = AccountState::of($account);

        if (! $state['active']) {
            throw new ApiException($guard === 'admin' ? ErrorCode::AccountDeactivated : ErrorCode::AccountSuspended);
        }

        if ((int) app(JWTAuth::class)->setToken((string) $request->bearerToken())->getPayload()->get('iat') < $state['valid_after']) {
            throw new ApiException(ErrorCode::Unauthenticated);
        }

        return $next($request);
    }
}
