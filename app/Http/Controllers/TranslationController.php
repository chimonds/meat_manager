<?php

namespace App\Http\Controllers;

use App\Support\Translations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The Translations page (administrators) and the changes the Android app lays over its own copy. */
class TranslationController extends Controller
{
    public function __construct(private Translations $translations) {}

    private function locale(string $locale): ?JsonResponse
    {
        return array_key_exists($locale, config('app.locales')) ? null
            : response()->json(['message' => __('That language is not available.'), 'code' => 'not_found'], 404);
    }

    private function adminOnly(Request $r): ?JsonResponse
    {
        return $r->user()->is_admin ? null
            : response()->json(['message' => __('Only an administrator can change this.'), 'code' => 'permission_denied'], 403);
    }

    /** Every text with its built-in translation and any change (administrators). */
    public function index(Request $r, string $locale): JsonResponse
    {
        if ($g = $this->adminOnly($r) ?? $this->locale($locale)) {
            return $g;
        }
        $file = $locale === 'en' ? [] : $this->translations->file($locale);
        $changes = $this->translations->overrides($locale);
        $rows = [];
        foreach ($this->translations->keys() as $key) {
            $original = $locale === 'en' ? $key : ($file[$key] ?? null);
            $rows[] = ['key' => $key, 'original' => $original, 'value' => $changes[$key] ?? null];
        }

        return response()->json($rows);
    }

    public function update(Request $r, string $locale): JsonResponse
    {
        if ($g = $this->adminOnly($r) ?? $this->locale($locale)) {
            return $g;
        }
        $data = $r->validate([
            'key' => ['required', 'string'],
            'value' => ['required', 'string', 'max:2000'],
        ]);
        if (! in_array($data['key'], $this->translations->keys(), true)) {
            return response()->json(['message' => __('That text is not used by the app.'), 'code' => 'invalid_argument'], 422);
        }
        $value = trim($data['value']);
        $needed = Translations::placeholders($data['key']);
        if ($needed !== Translations::placeholders($value)) {
            return response()->json([
                'message' => __('The translation must keep these placeholders exactly as they are: :list', ['list' => $needed ? implode(' ', $needed) : __('none')]),
                'code' => 'invalid_argument',
            ], 422);
        }
        $this->translations->set($locale, $data['key'], $value, $r->user()->name);

        return response()->json(['ok' => true]);
    }

    /** Back to the built-in translation. */
    public function reset(Request $r, string $locale): JsonResponse
    {
        if ($g = $this->adminOnly($r) ?? $this->locale($locale)) {
            return $g;
        }
        $data = $r->validate(['key' => ['required', 'string']]);
        $this->translations->reset($locale, $data['key']);

        return response()->json(['ok' => true]);
    }

    /** For the Android app: the changes to lay over its built-in copy. Public, like the text itself. */
    public function overrides(string $locale): JsonResponse
    {
        if ($g = $this->locale($locale)) {
            return $g;
        }

        return response()->json(['locale' => $locale, 'overrides' => (object) $this->translations->overrides($locale)]);
    }
}
