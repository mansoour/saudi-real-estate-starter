<?php

namespace App\Branding;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The site's identity set in administration: name per language, logo, browser-tab icon,
 * and the cookie notice. Stored as one
 * setting and cached as a plain array.
 */
class Branding
{
    private const KEY = 'branding';

    private const CACHE_KEY = 'saas.branding.v1';

    public const DISK = 'media';

    /** Lightness steps of the derived palette: shade => mix with white (+) or black (-). */
    private const SHADES = [50 => 0.95, 100 => 0.9, 200 => 0.75, 300 => 0.6, 400 => 0.35, 500 => 0.15, 600 => 0.0, 700 => -0.15, 800 => -0.3, 900 => -0.45, 950 => -0.6];

    /** @var array<string, mixed>|null The stored branding, read once per request. */
    private ?array $stored = null;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array{name: array<string, string>, logo_path: string|null, logo_en_path: string|null, favicon_path: string|null, login_bg_path: string|null, register_bg_path: string|null, share_path: string|null, cookie_notice: bool, cookie_text: array<string, string>}
     */
    public function all(): array
    {
        $stored = $this->stored ??= Cache::rememberForever(self::CACHE_KEY, function () {
            $json = DB::table('settings')->where('key', self::KEY)->value('value');

            return $json ? (json_decode($json, true) ?: []) : [];
        });

        return [
            'name' => $stored['name'] ?? [],
            'logo_path' => $stored['logo_path'] ?? null,
            'logo_en_path' => $stored['logo_en_path'] ?? null,
            'favicon_path' => $stored['favicon_path'] ?? null,
            'login_bg_path' => $stored['login_bg_path'] ?? null,
            'register_bg_path' => $stored['register_bg_path'] ?? null,
            'share_path' => $stored['share_path'] ?? null,
            'cookie_notice' => (bool) ($stored['cookie_notice'] ?? true),
            'cookie_text' => $stored['cookie_text'] ?? [],
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function save(array $values, User $actor): void
    {
        $current = $this->all();
        $new = array_merge($current, $values);
        $changed = array_keys(array_filter($new, fn ($value, $key) => $value !== ($current[$key] ?? null), ARRAY_FILTER_USE_BOTH));

        DB::table('settings')->updateOrInsert(['key' => self::KEY], [
            'value' => json_encode($new, JSON_UNESCAPED_UNICODE), 'updated_by' => $actor->id, 'updated_at' => now(), 'created_at' => now(),
        ]);
        Cache::forget(self::CACHE_KEY);
        $this->stored = null;

        if ($changed !== []) {
            $this->audit->record('branding.updated', metadata: ['fields' => $changed], actor: $actor);
        }
    }

    /**
     * The site name in the current language: the one saved in Admin -> Branding, else the
     * configured name for that language (SAAS_NAME_EN / SAAS_NAME_AR), else the English one.
     */
    public function name(?string $locale = null): string
    {
        $names = array_filter($this->all()['name']);
        $locale ??= app()->getLocale();
        $fallback = config('app.fallback_locale', 'en');

        return $names[$locale] ?? self::configuredName($locale) ?? $names[$fallback] ?? (string) self::configuredName($fallback);
    }

    /** The name set in config/saas.php for a language, or null. */
    public static function configuredName(string $locale): ?string
    {
        $name = config('saas.name.'.$locale);

        return is_string($name) && $name !== '' ? $name : null;
    }

    public function logoUrl(?string $locale = null): ?string
    {
        if (str_starts_with($locale ?? app()->getLocale(), 'en') && $this->path('logo_en')) {
            return $this->fileUrl('logo_en');
        }

        return $this->fileUrl('logo');
    }

    /**
     * The logo's width and height in pixels (for the img tag, so the page does not shift
     * while it loads), remembered per file as a plain array.
     *
     * @return array{0: int, 1: int}|null
     */
    public function logoSize(?string $locale = null): ?array
    {
        $kind = str_starts_with($locale ?? app()->getLocale(), 'en') && $this->path('logo_en') ? 'logo_en' : 'logo';
        $path = $this->path($kind);
        if (! $path) {
            return null;
        }

        $size = Cache::rememberForever('saas.branding.size.'.md5($path), function () use ($path): array {
            $info = @getimagesizefromstring((string) self::disk()->get($path));

            return $info ? [(int) $info[0], (int) $info[1]] : [];
        });

        return $size === [] ? null : $size;
    }

    public function faviconUrl(): ?string
    {
        return $this->fileUrl('favicon');
    }

    /** The background picture of the sign-in or sign-up page, when one is uploaded. */
    public function authBackgroundUrl(string $page): ?string
    {
        // Resetting a password is part of signing in: it uses the sign-in picture.
        $page = $page === 'forgot' ? 'login' : $page;

        return in_array($page, ['login', 'register'], true) ? $this->fileUrl($page.'_bg') : null;
    }

    /** The picture for shared links (og:image), when one is uploaded; else ShareImage makes one. */
    public function shareUrl(): ?string
    {
        return $this->fileUrl('share');
    }

    public function cookieNotice(): bool
    {
        return $this->all()['cookie_notice'];
    }

    public function cookieText(): string
    {
        $texts = array_filter($this->all()['cookie_text']);

        return $texts[app()->getLocale()] ?? $texts[config('app.fallback_locale', 'en')] ?? __('ui.cookies.text');
    }

    /**
     * @return array<int, string> shade => "r g b"
     */
    public function palette(string $hex): array
    {
        [$r, $g, $b] = sscanf(ltrim($hex, '#'), '%02x%02x%02x');
        $palette = [];

        foreach (self::SHADES as $shade => $mix) {
            $target = $mix >= 0 ? 255 : 0;
            $amount = abs($mix);
            $palette[$shade] = implode(' ', array_map(fn ($c) => (int) round($c + ($target - $c) * $amount), [$r, $g, $b]));
        }

        return $palette;
    }

    public function path(string $kind): ?string
    {
        return $this->all()[$kind.'_path'] ?? null;
    }

    private function fileUrl(string $kind): ?string
    {
        $path = $this->path($kind);

        return $path ? route('media.branding', $kind).'?v='.substr(md5($path), 0, 8) : null;
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }
}
