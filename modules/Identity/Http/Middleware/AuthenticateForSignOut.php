<?php

namespace Modules\Identity\Http\Middleware;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sign-out route guard. A valid access token gets the same checks as every protected route. An expired or missing one
 * is accepted when the refresh cookie is present, so the server can still end the session.
 */
class AuthenticateForSignOut
{
    public function __construct(private EnsureAccountActive $active) {}

    public function handle(Request $request, Closure $next, string $guard): Response
    {
        if (Auth::guard($guard)->check()) {
            return $this->active->handle($request, $next, $guard);
        }

        if ($request->cookie(config("identity.sessions.$guard.cookie"))) {
            return $next($request);
        }

        throw new ApiException(ErrorCode::Unauthenticated);
    }
}
