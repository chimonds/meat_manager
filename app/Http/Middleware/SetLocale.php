<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the language for this request: the signed-in person's own choice; before sign-in,
 * the language chosen on the sign-in page (web, ?lang=) or sent by the Android app
 * (Accept-Language). English otherwise.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $supported = array_keys(config('app.locales'));
        $user = $request->is('api/v1/*') ? $request->user('sanctum') : $request->user();
        $locale = $user?->locale;

        if (! $locale && $request->hasSession()) {
            $asked = (string) $request->query('lang', '');
            if (in_array($asked, $supported, true)) {
                $request->session()->put('locale', $asked);
            }
            $locale = $request->session()->get('locale');
        }
        if (! $locale && $request->is('api/v1/*') && $request->headers->has('Accept-Language')) {
            $locale = $request->getPreferredLanguage($supported);
        }

        // fallback_locale, not app.locale: setLocale() overwrites app.locale, so it would carry the
        // previous request's language into a long-running process.
        App::setLocale(in_array($locale, $supported, true) ? $locale : config('app.fallback_locale'));

        return $next($request);
    }
}
