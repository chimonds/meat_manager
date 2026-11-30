<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signs out anyone whose account an administrator has switched off. */
class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $u = $request->user();
        if ($u && ! $u->active) {
            // Android app requests carry a token and no session: sign out every device.
            $u->tokens()->delete();
            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
            }
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => __('Your account is switched off.'), 'code' => 'unauthenticated'], 401);
            }

            return redirect('/login')->withErrors(['email' => __('Your account is switched off. Ask an administrator.')]);
        }

        return $next($request);
    }
}
