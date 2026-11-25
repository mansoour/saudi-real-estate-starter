<?php

namespace App\Http\Controllers;

use App\Branding\Hero;
use App\Support\OptimizedImage;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * A homepage hero picture uploaded in Admin → Styling (system media stays on the server).
 */
class HeroImageController extends Controller
{
    public function __invoke(string $file): Response
    {
        $path = 'hero/'.$file;
        abort_unless(Hero::isUploadName($file) && Storage::disk('media')->exists($path), 404);

        return app(OptimizedImage::class)->response(Storage::disk('media'), $path, [
            'Content-Type' => ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][pathinfo($file, PATHINFO_EXTENSION)],
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
