<?php

namespace App\Http\Controllers;

use App\Branding\ShareImage;
use Symfony\Component\HttpFoundation\Response;

/**
 * The link-preview picture made from the current logo (og:image). Its address carries the
 * logo's version, so it is cached for good; a new logo gets a new address.
 */
class ShareImageController extends Controller
{
    public function __invoke(ShareImage $image): Response
    {
        $png = $image->png();
        abort_if($png === null, 404);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
