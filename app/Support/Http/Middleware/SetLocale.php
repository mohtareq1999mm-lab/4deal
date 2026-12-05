<?php

namespace App\Support\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    private const SUPPORTED = ['ar', 'en'];

    /**
     * Picks the first Accept-Language tag, in quality order, whose primary subtag is ar or en. Anything else is Arabic.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $locale = 'ar';

        foreach ($request->getLanguages() as $language) {
            $primary = strtolower((string) strtok($language, '_-'));

            if (in_array($primary, self::SUPPORTED, true)) {
                $locale = $primary;
                break;
            }
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
