<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The app's roles, enforced on the server. A role gives each page "none",
 * "view" or "add", plus an optional right to edit and remove records.
 * Administrators can do everything.
 */
class Access
{
    public const SECTIONS = ['sum', 'recv', 'slau', 'cold', 'sups', 'reg', 'chk', 'sales', 'paysec', 'custsec', 'repsec', 'prices', 'exps', 'expcat', 'pnl'];

    public static function builtIn(): array
    {
        $all = fn ($l) => array_fill_keys(self::SECTIONS, $l);

        return [
            'b-contributor' => ['perms' => $all('add'), 'manage' => false],
            'b-manager' => ['perms' => $all('add'), 'manage' => true],
            'b-viewer' => ['perms' => $all('view'), 'manage' => false],
            'b-none' => ['perms' => $all('none'), 'manage' => false],
        ];
    }

    /** Role id used for people with no role of their own (mirrors the page's curDefRole). */
    public static function defaultRoleId(): string
    {
        return DB::table('settings')->where('id', 'roledefault')->exists() ? 'b-none' : 'b-contributor';
    }

    public static function role(User $u): array
    {
        if ($u->is_admin) {
            return ['perms' => array_fill_keys(self::SECTIONS, 'add'), 'manage' => true];
        }
        $id = $u->role ?: self::defaultRoleId();
        $built = self::builtIn();
        if (isset($built[$id])) {
            return $built[$id];
        }
        $r = DB::table('roles')->where('id', $id)->first();
        if (! $r) {
            return $built[self::defaultRoleId()];
        }

        return ['perms' => json_decode($r->perms ?? '{}', true) ?: [], 'manage' => (bool) $r->manage];
    }

    public static function level(User $u, ?string $section): string
    {
        if ($u->is_admin) {
            return 'add';
        }
        if ($section === null) {
            return 'none';
        }

        return self::role($u)['perms'][$section] ?? 'none';
    }

    /** Can this person see any page at all? */
    public static function canRead(User $u): bool
    {
        if ($u->is_admin) {
            return true;
        }
        foreach (self::role($u)['perms'] as $l) {
            if ($l === 'view' || $l === 'add') {
                return true;
            }
        }

        return false;
    }

    /**
     * Why this person may not write to the collection, or null when they may.
     * $change: true for editing or removing an existing record, false for adding.
     */
    public static function denyWrite(User $u, string $col, bool $change): ?string
    {
        if (in_array($col, Collections::APP_ONLY, true)) {
            return 'These records are kept by the app itself.';
        }
        if ($u->is_admin) {
            return null;
        }
        if (in_array($col, Collections::ADMIN_ONLY, true)) {
            return 'Only an administrator can change this.';
        }
        if (self::level($u, Collections::SECTION[$col] ?? null) !== 'add') {
            return 'Your role cannot add or change records on this page.';
        }
        if ($change && ! in_array($col, Collections::ADD_MAY_CHANGE, true) && ! self::role($u)['manage']) {
            return 'Your role cannot edit or remove records.';
        }

        return null;
    }
}
