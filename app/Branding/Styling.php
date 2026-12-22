<?php

namespace App\Branding;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Shared website tokens, independent of uploaded identity assets. */
class Styling
{
    private const CACHE_KEY = 'saas.styling.v1';

    /** Light theme defaults; primary and accent come from config('saas.colors') when set. */
    public const COLORS = [
        // Teezaar: deep green #063724 (the scale's 800, so primary 600 is #094F33), gold #CDAA71, ivory #FCF4E7.
        'primary' => '#094F33', 'cream' => '#FCF4E7', 'accent' => '#CDAA71',
        'text' => '#10231A', 'sage' => '#F3E6D1', 'muted' => '#5B655F',
        'border' => '#EBDFCB', 'surface' => '#FFFFFF',
    ];

    public const DARK_COLORS = [
        'primary' => '#094F33', 'cream' => '#0B1510', 'accent' => '#CDAA71',
        'text' => '#F2EEE6', 'sage' => '#1F2C25', 'muted' => '#A7B0A9',
        'border' => '#2E3D34', 'surface' => '#16211B',
    ];

    public const LOCAL_FONTS = ['body' => 'Inter', 'heading' => 'Playfair Display', 'arabic' => 'Graphik Arabic'];

    /** Static families do not offer every intermediate weight. */
    public const GOOGLE_WEIGHTS = ['Lato' => '400;700', 'Tajawal' => '400;500;700'];

    public const GOOGLE_FONTS = [
        'body' => ['Inter', 'Inter Tight', 'DM Sans', 'Lato', 'Montserrat', 'Nunito Sans', 'Open Sans', 'Roboto'],
        'heading' => ['Playfair Display', 'Inter Tight', 'Inter', 'DM Sans', 'Lato', 'Montserrat', 'Nunito Sans', 'Open Sans', 'Roboto'],
        'arabic' => ['IBM Plex Sans Arabic', 'Alexandria', 'Cairo', 'Noto Sans Arabic', 'Tajawal'],
    ];

    public function __construct(private readonly AuditLogger $audit, private readonly Branding $branding) {}

    /** @return array{light: array<string, string>, dark: array<string, string>, fonts: array<string, string>} */
    public function defaults(): array
    {
        // Every font is shipped with the site, so a fresh install makes no remote font requests.
        $brand = array_filter([
            'primary' => self::hex(config('saas.colors.primary')),
            'accent' => self::hex(config('saas.colors.accent')),
        ]);

        return ['light' => [...self::COLORS, ...$brand], 'dark' => [...self::DARK_COLORS, ...$brand], 'fonts' => ['body' => 'local', 'heading' => 'local', 'arabic' => 'local']];
    }

    /** A six-digit hex colour in upper case, or null. */
    private static function hex(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtoupper($value) : null;
    }

    /** @return array{light: array<string, string>, dark: array<string, string>, fonts: array<string, string>} */
    public function all(): array
    {
        $stored = Cache::rememberForever(self::CACHE_KEY, function (): array {
            $json = DB::table('settings')->where('key', 'styling')->value('value');

            return $json ? (json_decode($json, true) ?: []) : [];
        });

        return array_replace_recursive($this->defaults(), $stored);
    }

    /** @param array{light: array<string, string>, dark: array<string, string>, fonts: array<string, string>} $values */
    public function save(array $values, User $actor): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'styling'], [
            'value' => json_encode($values), 'updated_by' => $actor->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Cache::forget(self::CACHE_KEY);
        $this->audit->record('styling.updated', metadata: ['fields' => array_keys($values)], actor: $actor);
    }

    /** @return array<string, string> */
    public function fontFamilies(): array
    {
        $families = [];
        foreach ($this->all()['fonts'] as $role => $choice) {
            $families[$role] = $choice === 'local' ? 'Site '.self::LOCAL_FONTS[$role] : $choice;
        }

        return $families;
    }

    /**
     * The font files a page in $locale draws its first screen with, for the page to fetch at once:
     * text then appears in its own font instead of changing font, and moving, a moment later.
     * Arabic pages: the site's Arabic font in regular, bold and black (the headings); other pages:
     * the text font's regular and semibold and the heading font's bold, Latin letters. A role on a
     * Google font is left out.
     *
     * @return list<string> addresses under /fonts
     */
    public function preloadFontFiles(string $locale): array
    {
        if (! is_file($css = public_path('fonts/fonts.css'))) {
            return [];
        }
        $fonts = $this->all()['fonts'];
        $wanted = $locale === 'ar'
            ? [['arabic', 'arabic', [400, 700, 900]]]
            : [['body', 'latin', [400, 600]], ['heading', 'latin', [700]]];
        $wanted = array_values(array_filter($wanted, fn (array $want): bool => $fonts[$want[0]] === 'local'));

        return Cache::rememberForever('saas.styling.preload-fonts.'.$locale.'.'.md5((string) json_encode($wanted)).'.'.filemtime($css), function () use ($css, $wanted): array {
            $files = [];
            foreach ($wanted as [$role, $subset, $weights]) {
                preg_match_all('#/\* '.$subset.' \*/\s*@font-face \{([^}]*)\}#', (string) file_get_contents($css), $faces);
                foreach ($faces[1] as $face) {
                    if (str_contains($face, "'Site ".self::LOCAL_FONTS[$role]."'") && preg_match('/font-weight: (\d+);/', $face, $weight)
                        && in_array((int) $weight[1], $weights, true) && preg_match('#url\(\./([^)]+)\)#', $face, $file)) {
                        $files[] = 'fonts/'.$file[1];
                    }
                }
            }

            return array_values(array_unique($files));
        });
    }

    public function googleFontsUrl(): ?string
    {
        $families = array_unique(array_filter($this->all()['fonts'], fn (string $font): bool => $font !== 'local'));
        if ($families === []) {
            return null;
        }

        return 'https://fonts.googleapis.com/css2?'.implode('&', array_map(
            fn (string $family): string => 'family='.urlencode($family).':wght@'.(self::GOOGLE_WEIGHTS[$family] ?? '400;500;600;700'), $families,
        )).'&display=swap';
    }

    public function cssVariables(): string
    {
        $settings = $this->all();
        $css = '';
        foreach (['light' => 'html:root', 'dark' => 'html:root.dark'] as $mode => $selector) {
            $css .= $selector.' { ';
            foreach ($this->tokens($settings[$mode], $mode === 'dark') as $name => $value) {
                $css .= "--{$name}: {$value}; ";
            }
            $css .= '} ';
        }
        $fonts = $this->fontFamilies();
        $css .= 'html:root { --font-body: Saudi Riyal, '.$fonts['body'].', '.$fonts['arabic'].', sans-serif; --font-heading: Saudi Riyal, '.$fonts['heading'].', '.$fonts['arabic'].', sans-serif; --font-arabic: Saudi Riyal, '.$fonts['arabic'].', sans-serif; }';

        return $css;
    }

    /**
     * Adapt existing brand/gray utilities as well as explicit semantic colours.
     *
     * @param  array<string, string>  $colors
     * @return array<string, string>
     */
    private function tokens(array $colors, bool $dark): array
    {
        $tokens = [];
        foreach ($colors as $name => $hex) {
            $tokens[$name] = $this->rgb($hex);
        }
        $palette = $this->branding->palette($colors['primary']);
        foreach ($palette as $shade => $rgb) {
            $tokens['brand-'.$shade] = $rgb;
        }
        $tokens['brand-50'] = $tokens['cream'];
        $tokens['brand-100'] = $tokens['sage'];
        $tokens['brand-200'] = $tokens['border'];
        foreach (array_keys($palette) as $shade) {
            $tokens['brand-fill-'.$shade] = $tokens['brand-'.$shade];
        }
        if ($dark) {
            foreach ([300 => 700, 400 => 500, 500 => 400, 600 => 300, 700 => 400, 800 => 300, 900 => 200, 950 => 100] as $shade => $source) {
                $tokens['brand-'.$shade] = $palette[$source];
            }
        }
        foreach ([50 => 'cream', 100 => 'sage', 200 => 'border', 300 => 'border', 400 => 'muted', 500 => 'muted', 600 => 'muted', 700 => 'text', 800 => 'text', 900 => 'text', 950 => 'text'] as $shade => $name) {
            $tokens['gray-'.$shade] = $tokens[$name];
        }
        $tokens['on-primary'] = $this->contrast($colors['primary']);
        $tokens['on-accent'] = $this->contrast($colors['accent']);

        return $tokens;
    }

    private function rgb(string $hex): string
    {
        return implode(' ', sscanf(ltrim($hex, '#'), '%02x%02x%02x'));
    }

    /** Choose the higher-contrast label colour using relative luminance. */
    private function contrast(string $hex): string
    {
        $channels = array_map(function (int $channel): float {
            $value = $channel / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, sscanf(ltrim($hex, '#'), '%02x%02x%02x'));
        $luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];

        return $luminance > 0.179 ? '0 0 0' : '255 255 255';
    }
}
