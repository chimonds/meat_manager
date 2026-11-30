<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Access;
use App\Support\DocumentStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** People: names for the screens, and staff accounts for administrators. */
class UserController extends Controller
{
    public function __construct(private DocumentStore $store) {}

    private function adminOnly(Request $r): ?JsonResponse
    {
        return $r->user()->is_admin ? null
            : response()->json(['message' => __('Only an administrator can manage accounts.'), 'code' => 'permission_denied'], 403);
    }

    /** Saves the signed-in person's language, for the web page and the Android app. */
    public function locale(Request $r): JsonResponse
    {
        $data = $r->validate(['locale' => ['required', Rule::in(array_keys(config('app.locales')))]]);
        $r->user()->forceFill(['locale' => $data['locale']])->save();

        return response()->json(['ok' => true, 'locale' => $data['locale']]);
    }

    /** {id: {name}} for the given ids. */
    public function profiles(Request $r): JsonResponse
    {
        $ids = array_slice(array_filter((array) $r->input('ids', []), 'is_scalar'), 0, 500);
        $out = [];
        foreach (User::whereIn('id', $ids)->get(['id', 'name']) as $u) {
            $out[(string) $u->id] = ['name' => $u->name];
        }

        return response()->json((object) $out);
    }

    public function search(Request $r): JsonResponse
    {
        if ($g = $this->adminOnly($r)) {
            return $g;
        }
        $q = trim((string) $r->query('q', ''));
        $users = User::query()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', '%'.addcslashes($q, '%_').'%')
                ->orWhere('email', 'like', '%'.addcslashes($q, '%_').'%')))
            ->orderBy('name')->limit(20)->get(['id', 'name', 'email']);

        return response()->json($users->map(fn ($u) => ['id' => (string) $u->id, 'name' => $u->name.' ('.$u->email.')'])->values());
    }

    /** Accounts list for the Users page (administrators only). */
    public function accounts(Request $r): JsonResponse
    {
        if ($g = $this->adminOnly($r)) {
            return $g;
        }

        return response()->json(User::orderBy('name')->get(['id', 'name', 'email', 'is_admin', 'active'])
            ->map(fn ($u) => ['id' => (string) $u->id, 'name' => $u->name, 'email' => $u->email, 'admin' => (bool) $u->is_admin, 'active' => (bool) $u->active])->values());
    }

    public function create(Request $r): JsonResponse
    {
        if ($g = $this->adminOnly($r)) {
            return $g;
        }
        $data = $r->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')],
            'password' => ['required', 'string', Password::min(8)],
            'role' => ['required', 'string', 'max:40'],
        ]);
        if (! isset(Access::builtIn()[$data['role']]) && ! DB::table('roles')->where('id', $data['role'])->exists()) {
            return response()->json(['message' => __('That role does not exist.'), 'code' => 'invalid_argument'], 422);
        }
        $u = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
        $u->forceFill(['role' => $data['role'], 'role_at' => (int) floor(microtime(true) * 1000)])->save();
        $this->store->bump('staff');

        return response()->json(['id' => (string) $u->id], 201);
    }

    public function password(Request $r, User $user): JsonResponse
    {
        if ($g = $this->adminOnly($r)) {
            return $g;
        }
        $data = $r->validate(['password' => ['required', 'string', Password::min(8)]]);
        $user->forceFill(['password' => $data['password'], 'remember_token' => null])->save();
        $user->tokens()->delete();

        return response()->json(['ok' => true]);
    }

    public function active(Request $r, User $user): JsonResponse
    {
        if ($g = $this->adminOnly($r)) {
            return $g;
        }
        if ($user->id === $r->user()->id) {
            return response()->json(['message' => __('You cannot switch off your own account.'), 'code' => 'invalid_argument'], 422);
        }
        $user->forceFill(['active' => $r->boolean('active'), 'remember_token' => null])->save();
        if (! $user->active) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->tokens()->delete();
        }

        return response()->json(['ok' => true]);
    }
}
