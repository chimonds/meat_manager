<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function show(): View
    {
        return view('login');
    }

    public function login(Request $r): RedirectResponse
    {
        $data = $r->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        $key = 'login:'.Str::lower($data['email']).'|'.$r->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $s = RateLimiter::availableIn($key);

            return back()->withInput($r->only('email'))
                ->withErrors(['email' => __('Too many attempts. Try again in :seconds seconds.', ['seconds' => $s])]);
        }
        if (! Auth::attempt(['email' => $data['email'], 'password' => $data['password'], 'active' => true], $r->boolean('remember'))) {
            RateLimiter::hit($key, 60);

            return back()->withInput($r->only('email'))
                ->withErrors(['email' => __('The email or password is not correct.')]);
        }
        RateLimiter::clear($key);
        $r->session()->regenerate();

        return redirect()->intended('/');
    }

    public function logout(Request $r): RedirectResponse
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect('/login');
    }
}
