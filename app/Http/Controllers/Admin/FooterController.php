<?php

namespace App\Http\Controllers\Admin;

use App\Branding\Footer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateFooterRequest;
use App\Support\OptimizedImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class FooterController extends Controller
{
    public function update(UpdateFooterRequest $request, Footer $footer): RedirectResponse
    {
        $footer->save($request->validated(), $request->user());

        return to_route('admin.branding.edit')->withFragment('footer')->with('status', 'footer-saved');
    }

    public function image(Footer $footer, string $file): Response
    {
        abort_unless(collect($footer->all()['assets'])->contains('file', $file) && Storage::disk('media')->exists('branding/footer/'.$file), 404);

        return app(OptimizedImage::class)->response(Storage::disk('media'), 'branding/footer/'.$file, [
            'Content-Type' => ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'svg' => 'image/svg+xml'][pathinfo($file, PATHINFO_EXTENSION)],
            'Cache-Control' => 'public, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff',
        ], 160); // Shown at most 120 px wide (logos in the footer).
    }
}
