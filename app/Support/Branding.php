<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The application's name, description and logo (Settings page, administrators only).
 * Shown on the web page, its sign-in page and in the Android app.
 */
class Branding
{
    public const DEFAULT_NAME = 'Butchery log';

    public const DEFAULT_DESCRIPTION = 'Receiving, slaughter, sales and payments';

    private const CACHE_KEY = 'branding';

    /**
     * Name and description as set (null when left at the default), whether there is a logo,
     * and a version that changes with every save (for cache-busting the logo URL).
     *
     * @return array{name: ?string, description: ?string, hasLogo: bool, version: int}
     */
    public function stored(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function () {
            $row = DB::table('branding')->where('id', 1)->first(['name', 'description', 'logo_type', 'updated_at']);

            return [
                'name' => $row->name ?? null,
                'description' => $row->description ?? null,
                'hasLogo' => (bool) ($row->logo_type ?? null),
                'version' => (int) ($row->updated_at ?? 0),
            ];
        });
    }

    /**
     * What to show: a custom name and description as typed; the defaults in the person's language.
     *
     * @return array{name: string, description: string, hasLogo: bool, version: int, custom: array{name: ?string, description: ?string}}
     */
    public function current(): array
    {
        $s = $this->stored();

        return [
            'name' => $s['name'] ?? self::DEFAULT_NAME,
            'description' => $s['description'] ?? __(self::DEFAULT_DESCRIPTION),
            'hasLogo' => $s['hasLogo'],
            'version' => $s['version'],
            'custom' => ['name' => $s['name'], 'description' => $s['description']],
        ];
    }

    /** @return array{type: string, bytes: string}|null */
    public function logo(): ?array
    {
        $row = DB::table('branding')->where('id', 1)->first(['logo', 'logo_type']);

        return $row && $row->logo_type ? ['type' => $row->logo_type, 'bytes' => base64_decode($row->logo)] : null;
    }

    /**
     * Saves the settings. Empty name or description go back to the defaults. A new logo
     * replaces the old one; $removeLogo takes it away.
     */
    public function save(?string $name, ?string $description, ?string $logoBytes, ?string $logoType, bool $removeLogo): void
    {
        $row = [
            'name' => $name !== null && trim($name) !== '' ? trim($name) : null,
            'description' => $description !== null && trim($description) !== '' ? trim($description) : null,
            'updated_at' => (int) floor(microtime(true) * 1000),
        ];
        if ($logoBytes !== null) {
            $row += ['logo' => base64_encode($logoBytes), 'logo_type' => $logoType];
        } elseif ($removeLogo) {
            $row += ['logo' => null, 'logo_type' => null];
        }
        DB::table('branding')->updateOrInsert(['id' => 1], $row);
        Cache::forget(self::CACHE_KEY);
    }
}
