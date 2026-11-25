<?php

namespace App\Http\Controllers;

use App\Branding\Branding;
use App\Support\OptimizedImage;
use Symfony\Component\HttpFoundation\Response;

/**
 * The site logo and browser-tab icon uploaded in administration. Raster images only (an
 * SVG served from this origin could run scripts). Versioned URLs, cached long.
 */
class BrandingMediaController extends Controller
{
    public const TYPES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'ico' => 'image/x-icon'];

    public function __invoke(Branding $branding, string $kind): Response
    {
        $path = $branding->path($kind);
        $type = self::TYPES[strtolower(pathinfo((string) $path, PATHINFO_EXTENSION))] ?? null;

        abort_unless($path && $type && Branding::disk()->exists($path), 404);

        return app(OptimizedImage::class)->response(Branding::disk(), $path, [
            'Content-Type' => $type,
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ], str_starts_with($kind, 'logo') ? (request()->integer('w') === 320 ? 320 : 480) : null);
    }
}
