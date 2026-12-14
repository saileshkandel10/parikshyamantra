<?php
namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Brand images (user-supplied ParikshyaMantra "P" logo).
 *
 * The PNGs live in public/images/ for normal hosting. Because the GitHub
 * snapshot push used for deployment is UTF-8 text only, identical copies are
 * also stored base64-encoded in resources/brand/*.b64 and served from here
 * when the binary file is absent (e.g. on Vercel).
 */
class BrandAssetController extends Controller
{
    private const FILES = [
        'logo.png', 'logo-white.png', 'favicon-32.png', 'icon-192.png',
        'icon-512.png', 'apple-touch-icon.png', 'og-image.png',
    ];

    public function image(string $file): Response
    {
        abort_unless(in_array($file, self::FILES, true), 404);
        $binary = public_path('images/'.$file);
        if (is_file($binary)) {
            return response(file_get_contents($binary), 200, $this->headers());
        }
        $encoded = resource_path('brand/'.$file.'.b64');
        abort_unless(is_file($encoded), 404);
        return response(base64_decode(trim(file_get_contents($encoded))), 200, $this->headers());
    }

    public function manifest(): JsonResponse
    {
        return response()->json([
            'name' => 'ParikshyaMantra',
            'short_name' => 'ParikshyaMantra',
            'description' => 'Learn. Practice. Achieve. Nepal exam preparation platform.',
            'start_url' => '/',
            'display' => 'standalone',
            'background_color' => '#0B2545',
            'theme_color' => '#0B2545',
            'icons' => [
                ['src' => '/images/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => '/images/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
            ],
        ]);
    }

    private function headers(): array
    {
        return [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=604800, immutable',
        ];
    }
}
