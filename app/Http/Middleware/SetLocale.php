<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    /**
     * Supported locales for this application.
     * Accept-Language negotiation is constrained to this list.
     */
    private const SUPPORTED = ['ar', 'en'];

    /**
     * Set the application locale for the current request.
     *
     * Locale resolution order:
     *   1. `Accept-Language` header — parsed and matched against supported locales
     *   2. `lang` query parameter — e.g. ?lang=en (useful for testing/debugging)
     *   3. `config('app.locale')` — the app default (currently 'ar')
     *
     * The locale is scoped to this request only — `app()->setLocale()` does not
     * persist across requests.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->query('lang')
            ?? $request->getPreferredLanguage(self::SUPPORTED)
            ?? config('app.locale');

        // Validate the query param against supported list to prevent arbitrary locale injection.
        if (! in_array($locale, self::SUPPORTED, strict: true)) {
            $locale = config('app.locale');
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
