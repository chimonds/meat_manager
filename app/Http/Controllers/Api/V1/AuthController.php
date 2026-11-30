<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\User;
use App\Support\Access;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** Sign-in for the Android app: each device gets its own access token. */
class AuthController extends ApiController
{
    public function login(Request $r): JsonResponse
    {
        $data = $r->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:120'],
        ]);
        $key = 'login:'.Str::lower($data['email']).'|'.$r->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $s = RateLimiter::availableIn($key);

            return $this->fail(__('Too many attempts. Try again in :seconds seconds.', ['seconds' => $s]), 429, 'too_many_attempts');
        }
        $user = User::where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, 60);

            return $this->fail('The email or password is not correct.', 401, 'invalid_credentials');
        }
        if (! $user->active) {
            return $this->fail('Your account is switched off. Ask an administrator.', 403, 'account_disabled');
        }
        RateLimiter::clear($key);
        $token = $user->createToken($data['device_name'])->plainTextToken;

        return response()->json(['token' => $token, 'user' => $this->profile($user)]);
    }

    public function me(Request $r): JsonResponse
    {
        return response()->json($this->profile($r->user()));
    }

    public function logout(Request $r): JsonResponse
    {
        $r->user()->currentAccessToken()->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * Who is signed in and what their role lets them do on each page.
     *
     * @return array{id: string, name: string, email: string, admin: bool, manage: bool, perms: array<string, string>, locale: string}
     */
    private function profile(User $u): array
    {
        $role = Access::role($u);
        $perms = [];
        foreach (Access::SECTIONS as $section) {
            $perms[$section] = Access::level($u, $section);
        }

        return [
            'id' => (string) $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'admin' => (bool) $u->is_admin,
            'manage' => (bool) $role['manage'],
            'perms' => $perms,
            'locale' => $u->locale ?: config('app.fallback_locale'),
        ];
    }
}
