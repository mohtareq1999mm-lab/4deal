<?php

namespace App\Support\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $language = strtolower(trim((string) $request->header('Accept-Language')));

        app()->setLocale($language === 'en' ? 'en' : 'ar');

        return $next($request);
    }
}
