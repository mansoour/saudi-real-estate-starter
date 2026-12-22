<?php

namespace App\Http\Controllers\Admin;

use App\Branding\Hero;
use App\Branding\Homepage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateHomepageSectionRequest;
use App\Support\OptimizedImage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class HomepageController extends Controller
{
    public function edit(Request $request, Homepage $homepage, Hero $hero): View
    {
        $heroSettings = $hero->all();
        if ($request->old('scenes') !== null) {
            $heroSettings = array_replace_recursive($heroSettings, Arr::only($request->old(), [
                'enabled', 'animations', 'autoplay', 'show_scene_buttons', 'show_pause_button', 'duration', 'background', 'bg_desktop_x', 'bg_desktop_y',
                'bg_mobile_x', 'bg_mobile_y', 'overlay_opacity', 'colors', 'buttons', 'scenes', 'logo',
            ]));
        }

        return view('admin.homepage.edit', ['homepage' => $homepage, 'hero' => $heroSettings, 'heroLibrary' => $hero->library()]);
    }

    public function update(UpdateHomepageSectionRequest $request, string $section, Homepage $homepage): RedirectResponse
    {
        $values = $request->validated();
        $values['enabled'] = $request->boolean('enabled');
        $values['texts'] = array_map(fn (array $texts): array => array_filter($texts, fn (?string $text): bool => filled($text)), $values['texts'] ?? []);
        if ($section === 'stats') {
            $values['animate'] = $request->boolean('animate');
            $values['metrics'] ??= [];
            $values['figures'] = array_map(fn (array $figure): array => ['mode' => $figure['mode'] ?? 'live', 'value' => (int) ($figure['value'] ?? 0)], $values['figures'] ?? []);
        }
        if ($section === 'testimonials') {
            $values['show_samples'] = (bool) ($values['show_samples'] ?? $homepage->section('testimonials')['show_samples']);
        }
        if ($section === 'banner') {
            $homepage->saveBanner($values, $request->user());
        } elseif (in_array($section, Homepage::IMAGE_SECTIONS, true)) {
            $removals = array_combine(array_map(fn (string $slot): string => 'remove_'.$slot, $homepage->slots($section)), array_map(fn (string $slot): bool => $request->boolean('remove_'.$slot), $homepage->slots($section)));
            $homepage->saveWithImage($section, [...$values, ...$removals, 'mirror' => $request->boolean('mirror')], $request->user());
        } elseif ($section === 'final') {
            $homepage->saveFinal([...$values, 'remove_background' => $request->boolean('remove_background')], $request->user());
        } else {
            $homepage->saveSection($section, $values, $request->user());
        }

        return to_route('admin.homepage.edit')->with('homepage_saved', $section);
    }

    /** The closing section's background picture. */
    public function finalBackground(Homepage $homepage, string $file): Response
    {
        $background = $homepage->finalBackground();
        abort_unless($background && $background['file'] === $file, 404);

        return app(OptimizedImage::class)->response(Storage::disk('media'), 'homepage/final/'.$file, [
            'Content-Type' => ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][pathinfo($file, PATHINFO_EXTENSION)],
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** The opening or the about picture. */
    public function image(Homepage $homepage, string $section, string $file): Response
    {
        abort_unless($homepage->uploadedImageFile($section, $file) !== null, 404);

        return app(OptimizedImage::class)->response(Storage::disk('media'), 'homepage/'.$section.'/'.$file, [
            'Content-Type' => ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][pathinfo($file, PATHINFO_EXTENSION)],
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function banner(Homepage $homepage, string $locale, string $file): Response
    {
        $banner = $homepage->banner($locale);
        abort_unless($banner && $banner['file'] === $file, 404);

        return app(OptimizedImage::class)->response(Storage::disk('media'), 'homepage/banners/'.$file, [
            'Content-Type' => ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][pathinfo($file, PATHINFO_EXTENSION)],
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
