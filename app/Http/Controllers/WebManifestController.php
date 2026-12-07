<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * The web app manifest: what a phone needs to put the site on the home screen. Public, and built here rather than as a
 * fixed file so that the name follows APP_NAME and the addresses work when the site lives in a sub-folder.
 */
class WebManifestController extends Controller
{
    public const THEME_COLOUR = '#111827';

    public function __invoke(): JsonResponse
    {
        $name = (string) config('app.name');
        $icon = fn (string $file, string $size, string $purpose = 'any') => [
            'src' => asset('icons/'.$file), 'sizes' => $size, 'type' => 'image/png', 'purpose' => $purpose,
        ];

        return response()->json([
            'name' => $name,
            // Home-screen labels are cut off after about a dozen letters.
            'short_name' => mb_strlen($name) <= 12 ? $name : trim(mb_substr($name, 0, 12)),
            'lang' => str_replace('_', '-', app()->getLocale()),
            // Signing in comes first for anyone who is not signed in.
            'start_url' => url('/dashboard'),
            'scope' => rtrim(url('/'), '/').'/',
            'display' => 'standalone',
            'background_color' => '#f3f4f6',
            'theme_color' => self::THEME_COLOUR,
            'icons' => [
                $icon('icon-192.png', '192x192'),
                $icon('icon-512.png', '512x512'),
                $icon('icon-maskable-512.png', '512x512', 'maskable'),
            ],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_SLASHES);
    }
}
