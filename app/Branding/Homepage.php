<?php

namespace App\Branding;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Homepage section visibility and localized copy, saved separately from hero artwork. */
class Homepage
{
    private const CACHE_KEY = 'saas.homepage.v1';

    /** @var array<string, mixed>|null */
    private ?array $values = null;

    public const SECTIONS = ['hero', 'about', 'projects', 'properties', 'testimonials', 'services', 'cities', 'stats', 'features', 'steps', 'banner', 'faq', 'final'];

    /** Sections with a picture staff upload (the opening picture, the about picture). */
    public const IMAGE_SECTIONS = ['hero', 'about'];

    /** The opening's pictures, in the order the carousel shows them: street-level homes around the main picture. */
    public const HERO_SLIDES = ['slide_1', 'slide_2', 'image', 'slide_3', 'slide_4', 'slide_5'];

    /** The pictures shipped with the site, shown until staff upload their own: [path under public, width, height]. */
    private const DEFAULT_IMAGES = [
        'hero' => ['images/home/hero.webp', 1920, 817],
        'hero.slide_1' => ['images/home/hero-1.webp', 1920, 819],
        'hero.slide_2' => ['images/home/hero-2.webp', 1920, 819],
        'hero.slide_3' => ['images/home/hero-3.webp', 1920, 819],
        'hero.slide_4' => ['images/home/hero-4.webp', 1920, 817],
        'hero.slide_5' => ['images/home/hero-5.webp', 1920, 817],
        'about' => ['images/home/about.webp', 1200, 900],
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->values ??= Cache::rememberForever(self::CACHE_KEY, function (): array {
            $json = DB::table('settings')->where('key', 'homepage')->value('value');

            return $json ? (json_decode($json, true) ?: []) : [];
        });
    }

    /**
     * The figures the stats section can show. Counted live (App\Support\SiteStats) except the
     * years of experience, which staff set; each can also be a number staff set, or the live
     * count plus one (Homepage > Statistics).
     */
    public const METRICS = ['years', 'deals', 'properties', 'cities', 'members', 'posts'];

    /**
     * How each statistic is shown: the live count from the database, a number staff set, or the
     * live count with a number staff set added (for what happened before this site, say).
     */
    public const STAT_MODES = ['live', 'fixed', 'boost'];

    /** How the About section is laid out: one wide card, or the classic three columns. */
    public const ABOUT_LAYOUTS = ['card', 'classic'];

    /** The closing section's darkening over its picture, in percent, until staff set it. */
    public const FINAL_OVERLAY = 60;

    /** Each section's own starting values: real reviews only. */
    private const SECTION_DEFAULTS = [
        'testimonials' => ['show_samples' => false],
        // The shipped opening picture has its building on the left: flipped on left-to-right pages it sits opposite the headline.
        'hero' => ['mirror' => true],
        'about' => ['layout' => 'card'],
        // Placeholder figures for staff to confirm in Homepage > Statistics.
        'stats' => ['metrics' => ['years', 'deals', 'properties'], 'figures' => [
            'years' => ['mode' => 'fixed', 'value' => 12], 'deals' => ['mode' => 'fixed', 'value' => 480], 'properties' => ['mode' => 'fixed', 'value' => 15],
        ]],
        // The home page follows the design: opening, about, services, featured properties, cities,
        // reviews. The other sections stay available in Admin > Home page, switched off.
        'features' => ['enabled' => false],
        'steps' => ['enabled' => false],
        'faq' => ['enabled' => false],
        'final' => ['enabled' => false],
    ];

    /** @return array{enabled: bool, texts: array<string, array<string, string>>, animate: bool, metrics: list<string>, show_cta: bool, show_samples: bool} */
    public function section(string $section): array
    {
        return array_replace([
            'enabled' => true, 'texts' => [], 'animate' => true, 'layout' => null,
            'metrics' => self::METRICS, 'figures' => [],
            'show_cta' => true, 'show_samples' => true,
            'background' => null, 'overlay' => self::FINAL_OVERLAY,
            'image' => null, 'slide_1' => null, 'slide_2' => null, 'slide_3' => null, 'slide_4' => null, 'slide_5' => null, 'video_url' => null, 'mirror' => false,
        ], self::SECTION_DEFAULTS[$section] ?? [], $this->all()[$section] ?? []);
    }

    public function enabled(string $section): bool
    {
        return (bool) $this->section($section)['enabled'];
    }

    /**
     * Each statistic's mode and number, as set in Homepage → Statistics.
     *
     * @return array<string, array{mode: string, value: int}>
     */
    public function statFigures(): array
    {
        $saved = (array) $this->section('stats')['figures'];
        $figures = [];
        foreach (self::METRICS as $metric) {
            $mode = $saved[$metric]['mode'] ?? 'live';
            $figures[$metric] = ['mode' => in_array($mode, self::STAT_MODES, true) ? $mode : 'live', 'value' => max(0, (int) ($saved[$metric]['value'] ?? 0))];
        }

        return $figures;
    }

    /** The number a statistic shows: its live count, the number set, or both added. */
    public function statValue(string $metric, int $live): int
    {
        $figure = $this->statFigures()[$metric] ?? ['mode' => 'live', 'value' => 0];

        return match ($figure['mode']) {
            'fixed' => $figure['value'],
            'boost' => $live + $figure['value'],
            default => $live,
        };
    }

    /** The closing section's background picture, if one is set. @return array{url: string, file: string, width: int, height: int, overlay: int}|null */
    public function finalBackground(): ?array
    {
        $section = $this->section('final');
        $image = $section['background'];
        if (! is_array($image) || ! preg_match('/^[a-z0-9]{24}\.(png|jpg|webp)$/D', (string) ($image['file'] ?? ''))
            || ! Storage::disk('media')->exists('homepage/final/'.$image['file'])) {
            return null;
        }

        return [...$image, 'url' => route('media.homepage-final', $image['file']), 'overlay' => max(0, min(90, (int) $section['overlay']))];
    }

    /**
     * Saves the closing section: its texts and switch, its background picture (a new one, kept,
     * or removed) and how much it is darkened.
     *
     * @param  array<string, mixed>  $values
     */
    public function saveFinal(array $values, User $actor): void
    {
        $background = $this->section('final')['background'];
        $obsolete = null;
        $upload = $values['background'] ?? null;
        if ($upload || ($values['remove_background'] ?? false)) {
            $obsolete = is_array($background) ? 'homepage/final/'.$background['file'] : null;
            $background = null;
        }
        if ($upload) {
            $extension = $upload->guessExtension() === 'jpeg' ? 'jpg' : $upload->guessExtension();
            $file = Str::lower(Str::random(24)).'.'.$extension;
            Storage::disk('media')->put('homepage/final/'.$file, $upload->getContent());
            [$width, $height] = getimagesize($upload->getRealPath());
            $background = ['file' => $file, 'width' => $width, 'height' => $height];
        }
        $this->saveSection('final', [
            'enabled' => (bool) $values['enabled'], 'texts' => $values['texts'] ?? [],
            'background' => $background, 'overlay' => (int) ($values['overlay'] ?? self::FINAL_OVERLAY),
        ], $actor);
        if ($obsolete) {
            Storage::disk('media')->delete($obsolete);
        }
    }

    /**
     * A section's picture (the opening or the about picture; for the opening, one of its
     * slides): the one staff uploaded, or the one shipped with the site.
     *
     * @return array{url: string, file: string|null, width: int, height: int, uploaded: bool}|null
     */
    public function image(string $section, string $slot = 'image'): ?array
    {
        if ($uploaded = $this->uploadedImage($section, $slot)) {
            return $uploaded;
        }
        $default = $slot === 'image' ? $section : $section.'.'.$slot;
        if (! isset(self::DEFAULT_IMAGES[$default])) {
            return null;
        }
        [$path, $width, $height] = self::DEFAULT_IMAGES[$default];

        return ['url' => asset($path), 'file' => null, 'width' => $width, 'height' => $height, 'uploaded' => false];
    }

    /**
     * The opening carousel's pictures, in order.
     *
     * @return list<array{url: string, file: string|null, width: int, height: int, uploaded: bool}>
     */
    public function heroSlides(): array
    {
        return array_values(array_filter(array_map(fn (string $slot): ?array => $this->image('hero', $slot), self::HERO_SLIDES)));
    }

    /** @return array{url: string, file: string, width: int, height: int, uploaded: bool}|null */
    public function uploadedImage(string $section, string $slot = 'image'): ?array
    {
        $image = in_array($section, self::IMAGE_SECTIONS, true) && in_array($slot, $this->slots($section), true) ? $this->section($section)[$slot] : null;
        if (! is_array($image) || ! preg_match('/^[a-z0-9]{24}\.(png|jpg|webp)$/D', (string) ($image['file'] ?? ''))
            || ! Storage::disk('media')->exists('homepage/'.$section.'/'.$image['file'])) {
            return null;
        }

        return [...$image, 'url' => route('media.homepage-image', [$section, $image['file']]), 'uploaded' => true];
    }

    /** The uploaded picture of a section with this file name, whichever slide it is. @return array{url: string, file: string, width: int, height: int, uploaded: bool}|null */
    public function uploadedImageFile(string $section, string $file): ?array
    {
        foreach ($this->slots($section) as $slot) {
            $image = $this->uploadedImage($section, $slot);
            if ($image && $image['file'] === $file) {
                return $image;
            }
        }

        return null;
    }

    /**
     * The picture slots of a section: the opening has its carousel's, the others one.
     *
     * @return list<string>
     */
    public function slots(string $section): array
    {
        return $section === 'hero' ? self::HERO_SLIDES : ['image'];
    }

    /**
     * Saves a section with a picture: its texts and switch, its pictures (each a new one, kept
     * or removed; the opening has one per slide) and, for the opening, the tour video's address.
     *
     * @param  array<string, mixed>  $values
     */
    public function saveWithImage(string $section, array $values, User $actor): void
    {
        $pictures = [];
        $obsolete = [];
        foreach ($this->slots($section) as $slot) {
            $image = $this->section($section)[$slot];
            $upload = $values[$slot] ?? null;
            if ($upload || ($values['remove_'.$slot] ?? false)) {
                if (is_array($image)) {
                    $obsolete[] = 'homepage/'.$section.'/'.$image['file'];
                }
                $image = null;
            }
            if ($upload) {
                $extension = $upload->guessExtension() === 'jpeg' ? 'jpg' : $upload->guessExtension();
                $file = Str::lower(Str::random(24)).'.'.$extension;
                Storage::disk('media')->put('homepage/'.$section.'/'.$file, $upload->getContent());
                [$width, $height] = getimagesize($upload->getRealPath());
                $image = ['file' => $file, 'width' => $width, 'height' => $height];
            }
            $pictures[$slot] = $image;
        }
        $this->saveSection($section, [
            'enabled' => (bool) $values['enabled'], 'texts' => $values['texts'] ?? [], ...$pictures,
            'video_url' => $section === 'hero' ? (($values['video_url'] ?? null) ?: null) : null,
            'mirror' => $section === 'hero' && (bool) ($values['mirror'] ?? false),
            'layout' => $section === 'about' && in_array($values['layout'] ?? null, self::ABOUT_LAYOUTS, true) ? $values['layout'] : null,
        ], $actor);
        foreach ($obsolete as $path) {
            Storage::disk('media')->delete($path);
        }
    }

    /** @return array{url: string, file: string, width: int, height: int, link: ?string}|null */
    public function banner(string $locale): ?array
    {
        $image = $this->all()['banner']['images'][$locale] ?? null;
        if (! $image || ! in_array($locale, ['ar', 'en'], true)
            || ! preg_match('/^[a-z0-9]{24}\.(png|jpg|webp)$/D', $image['file'])
            || ! Storage::disk('media')->exists('homepage/banners/'.$image['file'])) {
            return null;
        }

        return [...$image, 'url' => route('media.homepage-banner', [$locale, $image['file']]), 'link' => $this->all()['banner']['links'][$locale] ?? null];
    }

    /** @param array<string, mixed> $values */
    public function saveBanner(array $values, User $actor): void
    {
        $images = $this->all()['banner']['images'] ?? [];
        $links = $this->all()['banner']['links'] ?? [];
        $obsolete = [];
        foreach (['ar', 'en'] as $locale) {
            if (array_key_exists('banner_'.$locale.'_url', $values)) {
                $links[$locale] = $values['banner_'.$locale.'_url'];
            }
            $upload = $values['banner_'.$locale] ?? null;
            if ($upload || ($values['remove_'.$locale] ?? false)) {
                if (isset($images[$locale])) {
                    $obsolete[] = 'homepage/banners/'.$images[$locale]['file'];
                }
                unset($images[$locale]);
            }
            if ($upload) {
                $extension = $upload->guessExtension() === 'jpeg' ? 'jpg' : $upload->guessExtension();
                $file = Str::lower(Str::random(24)).'.'.$extension;
                Storage::disk('media')->put('homepage/banners/'.$file, $upload->getContent());
                [$width, $height] = getimagesize($upload->getRealPath());
                $images[$locale] = ['file' => $file, 'width' => $width, 'height' => $height];
            }
        }
        $this->saveSection('banner', ['enabled' => (bool) $values['enabled'], 'texts' => [], 'images' => $images, 'links' => $links], $actor);
        Storage::disk('media')->delete($obsolete);
    }

    /** @return list<string> */
    public function copyKeys(string $section): array
    {
        $home = array_keys(Arr::dot(__('public.home', [], 'en')));
        $keys = array_filter($home, function (string $key) use ($section): bool {
            return match ($section) {
                'stats' => str_starts_with($key, 'stats.'),
                'projects' => str_starts_with($key, 'projects_'),
                'properties' => str_starts_with($key, 'properties_'),
                'about' => str_starts_with($key, 'about_'),
                'services' => str_starts_with($key, 'services'),
                'cities' => str_starts_with($key, 'cities_'),
                'features' => str_starts_with($key, 'features'),
                'steps' => str_starts_with($key, 'steps_tools'),
                'testimonials' => str_starts_with($key, 'testimonials_'),
                'faq' => str_starts_with($key, 'faq_'),
                'final' => str_starts_with($key, 'final_') || $key === 'notice',
                'hero' => in_array($key, ['eyebrow', 'headline', 'intro', 'cta_browse', 'cta_tour']),
                default => false,
            };
        });
        $keys = array_map(fn (string $key): string => 'public.home.'.$key, array_values($keys));

        return $keys;
    }

    public function field(string $key): string
    {
        return str_replace('.', '__', $key);
    }

    /** @param array<string, mixed> $replace */
    public function text(string $key, array $replace = []): string
    {
        $field = $this->field($key);
        $locale = app()->getLocale();
        foreach (self::SECTIONS as $section) {
            $texts = $this->all()[$section]['texts'][$field] ?? [];
            $text = $texts[$locale] ?? $texts[config('app.fallback_locale', 'en')] ?? null;
            if (filled($text)) {
                foreach ($replace as $name => $value) {
                    $text = str_replace(':'.$name, (string) $value, $text);
                }

                return $text;
            }
        }

        return __($key, $replace);
    }

    /** @param array<string, mixed> $values */
    public function saveSection(string $section, array $values, User $actor): void
    {
        DB::transaction(function () use ($section, $values, $actor): void {
            DB::table('settings')->insertOrIgnore(['key' => 'homepage', 'value' => '{}', 'created_at' => now(), 'updated_at' => now()]);
            $current = json_decode(DB::table('settings')->where('key', 'homepage')->lockForUpdate()->value('value'), true) ?: [];
            $current[$section] = $values;
            DB::table('settings')->where('key', 'homepage')->update([
                'value' => json_encode($current, JSON_UNESCAPED_UNICODE), 'updated_by' => $actor->id, 'updated_at' => now(),
            ]);
            $this->audit->record('homepage.updated', metadata: ['section' => $section], actor: $actor);
        });
        Cache::forget(self::CACHE_KEY);
        $this->values = null;
    }
}
