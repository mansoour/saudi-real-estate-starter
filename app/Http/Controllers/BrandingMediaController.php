<?php

namespace App\Http\Controllers;

use App\Branding\Branding;
use App\Support\OptimizedImage;
use Symfony\Component\HttpFoundation\Response;

/**
 * The site logo, browser-tab icon, sign-in pictures and share cover uploaded in administration. Raster images only (an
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

        $headers = [
            'Content-Type' => $type,
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ];
        // The share cover stays the JPEG it was cut to: link-preview apps read JPEG reliably,
        // and a cache in front of the site must not keep a WebP copy for them.
        if ($kind === 'share') {
            return Branding::disk()->response($path, null, $headers);
        }

        return app(OptimizedImage::class)->response(Branding::disk(), $path, [
            'Content-Type' => $type,
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ], str_starts_with($kind, 'logo') ? (request()->integer('w') === 320 ? 320 : 480) : null);
    }
}
