<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The text of the app in each language: the built-in translations in lang/<locale>.json (keyed by
 * the English text) and the changes an administrator made on the Translations page.
 * English needs no file; its changes are overrides of the English text itself.
 */
class Translations
{
    /** The built-in translations of a language. */
    public function file(string $locale): array
    {
        $path = lang_path($locale.'.json');

        return is_file($path) ? (json_decode(file_get_contents($path), true) ?: []) : [];
    }

    /**
     * Every text the app shows (the English keys), in the order of the Swahili file.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        $keys = [];
        foreach (array_keys(config('app.locales')) as $locale) {
            $keys += array_fill_keys(array_keys($this->file($locale)), true);
        }

        return array_keys($keys);
    }

    /**
     * An administrator's changes, English text => translation.
     *
     * @return array<string, string>
     */
    public function overrides(string $locale): array
    {
        try {
            return Cache::rememberForever($this->cacheKey($locale), fn () => DB::table('translation_overrides')
                ->where('locale', $locale)->pluck('value', 'key')->all());
        } catch (Throwable) {
            return []; // before the table exists (a fresh install, mid-migration)
        }
    }

    /** What the page and the app use: the built-in translations with the changes on top. */
    public function dictionary(string $locale): array
    {
        // `+` keeps the first value for a key (the change) and never renumbers keys.
        return $this->overrides($locale) + ($locale === 'en' ? [] : $this->file($locale));
    }

    /** The :placeholders a text uses, which a translation must keep. */
    public static function placeholders(string $text): array
    {
        preg_match_all('/:[a-z]+/', $text, $m);
        $found = array_values(array_unique($m[0]));
        sort($found);

        return $found;
    }

    public function set(string $locale, string $key, string $value, string $by): void
    {
        DB::table('translation_overrides')->updateOrInsert(
            ['locale' => $locale, 'key_hash' => hash('sha256', $key)],
            ['key' => $key, 'value' => $value, 'updated_by' => $by, 'updated_at' => (int) floor(microtime(true) * 1000)],
        );
        Cache::forget($this->cacheKey($locale));
    }

    public function reset(string $locale, string $key): void
    {
        DB::table('translation_overrides')->where('locale', $locale)->where('key_hash', hash('sha256', $key))->delete();
        Cache::forget($this->cacheKey($locale));
    }

    private function cacheKey(string $locale): string
    {
        return 'translation_overrides.'.$locale;
    }
}
