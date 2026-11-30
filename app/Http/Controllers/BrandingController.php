<?php

namespace App\Http\Controllers;

use App\Support\Branding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The application's name, description and logo. */
class BrandingController extends Controller
{
    /** Largest logo accepted, in kilobytes. */
    public const MAX_LOGO_KB = 512;

    public function __construct(private Branding $branding) {}

    /** The logo image. Public: the sign-in pages show it. */
    public function logo(Request $r): Response
    {
        $logo = $this->branding->logo();
        if (! $logo) {
            abort(404);
        }
        $etag = '"'.$this->branding->stored()['version'].'"';
        $headers = [
            'Content-Type' => $logo['type'],
            'ETag' => $etag,
            // The page links the logo with ?v=<version>, so a cached copy is never out of date.
            'Cache-Control' => $r->has('v') ? 'public, max-age=31536000, immutable' : 'public, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ];
        if ($r->header('If-None-Match') === $etag) {
            return response('', 304, $headers);
        }

        return response($logo['bytes'], 200, $headers);
    }

    /** For the Android app, before and after sign-in. Public. */
    public function show(): JsonResponse
    {
        $b = $this->branding->current();

        return response()->json([
            'name' => $b['name'],
            'description' => $b['description'],
            'logo' => $b['hasLogo'] ? '/brand/logo?v='.$b['version'] : null,
            'version' => $b['version'],
        ]);
    }

    /** Saves the settings (administrators only). */
    public function update(Request $r): JsonResponse
    {
        if (! $r->user()->is_admin) {
            return response()->json(['message' => __('Only an administrator can change this.'), 'code' => 'permission_denied'], 403);
        }
        $data = $r->validate([
            'name' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:160'],
            // Pictures only (no SVG, which can carry scripts).
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,gif', 'max:'.self::MAX_LOGO_KB],
            'removeLogo' => ['nullable', 'boolean'],
        ], [
            'logo.mimes' => __('The logo must be a PNG, JPG, WebP or GIF picture.'),
            'logo.max' => __('The logo must be :kb KB or smaller.', ['kb' => self::MAX_LOGO_KB]),
        ]);
        $file = $r->file('logo');
        $this->branding->save(
            $data['name'] ?? null,
            $data['description'] ?? null,
            $file ? $file->get() : null,
            $file ? $file->getMimeType() : null,
            $r->boolean('removeLogo'),
        );

        return response()->json($this->branding->current());
    }
}
