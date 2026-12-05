<?php

namespace App\Support\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Always makes a new id. Any incoming X-Request-Id is ignored (ADR 0006).
 * Context adds the id to every log line and to queued jobs.
 */
class RequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        Context::add('request_id', (string) Str::uuid());

        $response = $next($request);
        $response->headers->set('X-Request-Id', Context::get('request_id'));

        return $response;
    }
}
