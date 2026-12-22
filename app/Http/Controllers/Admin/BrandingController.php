<?php

namespace App\Http\Controllers\Admin;

use App\Branding\Branding;
use App\Branding\Footer;
use App\Branding\Styling;
use App\Http\Controllers\Controller;
use App\Localization\LocaleRegistry;
use App\Support\SharePicture;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * The site's name per language, logo, browser-tab icon and cookie notice.
 */
class BrandingController extends Controller
{
    public function edit(Branding $branding, Styling $styling, Footer $footer): View
    {
        return view('admin.branding.edit', ['branding' => $branding->all(), 'service' => $branding, 'styling' => $styling->all(), 'defaults' => $styling->defaults(), 'footer' => $footer->all(), 'footerService' => $footer]);
    }

    public function update(Request $request, Branding $branding, LocaleRegistry $locales): RedirectResponse
    {
        $rules = [
            'cookie_notice' => ['boolean'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:min_height=32,max_width=2000,max_height=1000'],
            'logo_en' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:min_height=32,max_width=2000,max_height=1000'],
            'favicon' => ['nullable', 'file', 'mimes:png,ico', 'max:256'],
            'login_bg' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:4096', 'dimensions:min_width=1000,min_height=1000,max_width=5000,max_height=5000'],
            'register_bg' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:4096', 'dimensions:min_width=1000,min_height=1000,max_width=5000,max_height=5000'],
            'share' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:4096', 'dimensions:min_width=1200,min_height=600,max_width=5000,max_height=5000'],
            'remove_share' => ['boolean'],
            'remove_logo' => ['boolean'],
            'remove_logo_en' => ['boolean'],
            'remove_favicon' => ['boolean'],
        ];
        foreach ($locales->codes() as $code) {
            $rules["name.{$code}"] = ['nullable', 'string', 'max:60'];
            $rules["cookie_text.{$code}"] = ['nullable', 'string', 'max:500'];
        }
        $data = $request->validate($rules);

        $values = [
            'name' => array_filter($data['name'] ?? [], fn ($v) => filled($v)),
            'cookie_notice' => $request->boolean('cookie_notice'),
            'cookie_text' => array_filter($data['cookie_text'] ?? [], fn ($v) => filled($v)),
        ];

        foreach (['logo', 'logo_en', 'favicon', 'login_bg', 'register_bg', 'share'] as $kind) {
            if ($request->boolean("remove_{$kind}")) {
                $this->deleteFile($branding->path($kind));
                $values["{$kind}_path"] = null;
            }

            if ($request->file($kind) instanceof UploadedFile) {
                $this->deleteFile($branding->path($kind));
                $values["{$kind}_path"] = $this->store($request->file($kind), $kind);
            }
        }

        $branding->save($values, $request->user());

        return redirect()->route('admin.branding.edit')->with('status', 'saved');
    }

    private function store(UploadedFile $file, string $kind): string
    {
        // The share cover is cut to the size apps show (1200 × 630) and kept as a JPEG.
        if ($kind === 'share' && ($jpeg = SharePicture::cover($file->getContent(), SharePicture::WIDTH, SharePicture::HEIGHT)) !== null) {
            $path = 'branding/share-'.Str::random(8).'.jpg';
            Branding::disk()->put($path, $jpeg);

            return $path;
        }

        $extension = strtolower($file->getClientOriginalExtension()) === 'ico' ? 'ico' : ($file->guessExtension() === 'jpeg' ? 'jpg' : $file->guessExtension());
        $path = "branding/{$kind}-".Str::random(8).'.'.$extension;
        Branding::disk()->put($path, $file->getContent());

        return $path;
    }

    private function deleteFile(?string $path): void
    {
        if ($path) {
            Branding::disk()->delete($path);
        }
    }
}
