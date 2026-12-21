<?php

namespace App\Branding;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The animated homepage hero (Admin → Styling → Homepage hero): one shared background,
 * two shared buttons, and up to three scenes, each with its own text and foreground
 * artwork. Settings live in the `settings` table under `hero`; anything not saved falls
 * back to defaults() so the frontend and the admin form always agree.
 *
 * Artwork is referenced as `builtin:<name>` (public/hero/web/<name>.webp, neutral placeholder
 * art shipped with the starter: replace the files to rebrand) or `upload:<file>` (the media disk, under hero/).
 */
class Hero
{
    private const CACHE_KEY = 'saas.hero.v1';

    public const SCENES = 3;

    public const ELEMENTS_PER_SCENE = 6;

    public const ROLES = ['laptop', 'document', 'toggle', 'profile', 'checkmark', 'plane', 'phone', 'extension', 'badge', 'tablet', 'globe', 'bell', 'card', 'element'];

    /** Entrance styles and how long each one runs by default, in milliseconds (each picture can override it). */
    public const ENTRANCES = ['rise-scale' => 800, 'rise' => 800, 'drop' => 650, 'from-right' => 600, 'from-left' => 600, 'pop' => 450, 'diagonal' => 750, 'fade' => 600];

    /**
     * A picture is placed by its centre inside the illustration area, or by its bottom edge
     * on the hero's lower boundary (for a device cut off at the bottom, like scene 2's phone).
     */
    public const ANCHORS = ['center', 'bottom'];

    /** Defaults that keep at least 4.5:1 contrast on the built-in background. */
    public const COLORS = [
        'title' => '#0F172A', 'description' => '#475569', 'accent' => '#0EA5E9',
        'primary_bg' => '#4F46E5', 'primary_text' => '#FFFFFF', 'primary_hover_bg' => '#4338CA', 'primary_hover_text' => '#FFFFFF',
        'secondary_bg' => '#FFFFFF', 'secondary_text' => '#3730A3', 'secondary_border' => '#4F46E5',
        'secondary_hover_bg' => '#E0E7FF', 'secondary_hover_text' => '#3730A3',
        'overlay' => '#F8FAFC',
    ];

    /** Supplied artwork shipped with the site: name => [width, height] of the trimmed WebP. */
    public const BUILTIN = [
        'background' => [1983, 793],
        'scene-1-laptop' => [1100, 706],
        'scene-1-document' => [520, 591],
        'scene-1-toggle' => [520, 320],
        'scene-1-profile-card' => [520, 432],
        'scene-1-checkmark' => [320, 327],
        'scene-1-paper-plane' => [420, 257],
        'scene-2-phone' => [760, 1090],
        'scene-2-document' => [520, 583],
        'scene-2-extension' => [520, 406],
        'scene-2-badge' => [360, 355],
        'scene-3-tablet' => [760, 1139],
        'scene-3-globe' => [480, 406],
        'scene-3-bell' => [520, 354],
        'scene-3-card' => [400, 444],
    ];

    /** Smaller copies of the built-in background, for responsive loading. */
    public const BACKGROUND_WIDTHS = [760, 1280, 1983];

    private const UPLOAD_FOLDER = 'hero';

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        $text = fn (string $key, string $locale): string => __('public.hero.'.$key, [], $locale);
        /**
         * One picture: role, asset, centre x/y (or bottom edge y when anchored to the bottom), width,
         * layer, shown on phones, entrance, delay (ms), entrance distance (px; % smaller for "pop"),
         * idle float [x px, y px, rotation degrees, seconds], anchor, descent with scroll,
         * entrance duration (ms; the entrance style's own duration when null), and how far it
         * drifts while the visitor scrolls (px, negative is up; it also fades and blurs).
         */
        $element = fn (string $role, ?string $asset, int $x, int $y, int $w, int $z, bool $mobile, string $enter, int $delay, int $distance, array $float, string $anchor = 'center', bool $descend = false, ?int $duration = null, int $drift = 0): array => [
            'role' => $role, 'asset' => $asset, 'x' => $x, 'y' => $y, 'w' => $w, 'z' => $z,
            'mobile' => $mobile, 'float' => $float !== [0, 0, 0, 0], 'enter' => $enter, 'delay' => $delay, 'enter_distance' => $distance,
            'enter_duration' => $duration ?? self::ENTRANCES[$enter],
            'float_x' => $float[0], 'float_y' => $float[1], 'float_rotate' => $float[2], 'float_seconds' => $float[3] ?: 5,
            'anchor' => $anchor, 'descend' => $descend, 'scroll_drift' => $drift,
        ];
        $empty = fn (): array => $element('element', null, 50, 50, 25, 1, true, 'fade', 0, 16, [0, 5, 0, 5]);
        $slots = fn (array $elements): array => array_pad($elements, self::ELEMENTS_PER_SCENE, $empty());
        $scene = fn (string $key, bool $enabled, int $order, array $elements, array $descent = []): array => [
            'key' => $key,
            'name' => __('admin.hero.scene_names.'.$key),
            'enabled' => $enabled,
            'order' => $order,
            'title_ar' => $text("scenes.{$key}.title", 'ar'),
            'title_en' => $text("scenes.{$key}.title", 'en'),
            'description_ar' => $text("scenes.{$key}.description", 'ar'),
            'description_en' => $text("scenes.{$key}.description", 'en'),
            // The figure anchored to the bottom can sink behind the next section as the visitor scrolls.
            'descent' => $descent + ['enabled' => false, 'mobile' => false, 'range' => 75, 'travel' => 100, 'blur' => 6],
            'elements' => $slots($elements),
        ];

        // Positions are % of the illustration area (5:4); width is % of that area's width.
        // Arranged so nothing covers another object's key part.
        $sceneOne = [
            $element('laptop', 'builtin:scene-1-laptop', 52, 60, 62, 1, true, 'rise-scale', 150, 30, [0, 0, 0, 0], drift: -40),
            $element('document', 'builtin:scene-1-document', 57, 36, 23, 4, true, 'drop', 350, 24, [3, 14, 2, 4.5], drift: -150),
            $element('toggle', 'builtin:scene-1-toggle', 79, 21, 21, 5, true, 'from-right', 500, 24, [4, 10, -2, 4], drift: -120),
            $element('profile', 'builtin:scene-1-profile-card', 21, 66, 25, 3, true, 'from-left', 650, 24, [-4, 12, -2, 5], drift: -90),
            $element('checkmark', 'builtin:scene-1-checkmark', 15, 31, 12, 2, true, 'pop', 800, 15, [0, 10, 0, 3.5], drift: -170),
            $element('plane', 'builtin:scene-1-paper-plane', 91, 54, 16, 2, true, 'diagonal', 950, 40, [10, 12, 4, 5], drift: -190),
        ];
        // The phone stands on the lower edge (cut off at the bottom); the objects sit close around it.
        $sceneTwo = [
            $element('phone', 'builtin:scene-2-phone', 46, 100, 54, 2, true, 'rise', 0, 24, [0, 0, 0, 0], 'bottom', true),
            $element('document', 'builtin:scene-2-document', 27, 46, 21, 3, true, 'drop', 300, 20, [3, 14, 2, 4.5], drift: -150),
            $element('extension', 'builtin:scene-2-extension', 70, 30, 21, 3, true, 'from-right', 450, 20, [4, 10, -2, 4], drift: -120),
            $element('badge', 'builtin:scene-2-badge', 73, 72, 14, 4, true, 'pop', 600, 10, [0, 10, 0, 3.5], drift: -170),
        ];
        // The tablet stands on the lower edge too.
        $sceneThree = [
            $element('tablet', 'builtin:scene-3-tablet', 46, 100, 50, 2, true, 'rise', 0, 24, [0, 0, 0, 0], 'bottom', true),
            $element('globe', 'builtin:scene-3-globe', 27, 44, 21, 3, true, 'rise', 300, 20, [3, 14, 2, 4.5], duration: 650, drift: -150),
            $element('bell', 'builtin:scene-3-bell', 71, 26, 21, 3, true, 'drop', 450, 20, [4, 10, -3, 4], duration: 600, drift: -120),
            // The card rests partly over the right side of the tablet.
            $element('card', 'builtin:scene-3-card', 66, 64, 12, 4, true, 'from-right', 600, 20, [-3, 10, 2, 5], drift: -170),
        ];

        return [
            // Off until staff switch it on: the home page opens with the property search.
            'enabled' => false,
            'animations' => true,
            'autoplay' => true,
            // The scene selectors and the pause/play button can be hidden separately.
            'show_scene_buttons' => true,
            'show_pause_button' => false,
            'duration' => 5,
            'logo' => ['enabled' => false, 'scroll' => false, 'trigger' => 80, 'width' => 180, 'target_width' => 80, 'blur' => 6, 'image' => null],
            'background' => 'builtin:background',
            'bg_desktop_x' => 0,
            'bg_desktop_y' => 60,
            'bg_mobile_x' => 78,
            'bg_mobile_y' => 100,
            'overlay_opacity' => 0,
            'colors' => self::COLORS,
            'uploads' => [],
            'buttons' => [
                ['enabled' => true, 'label_ar' => $text('buttons.start', 'ar'), 'label_en' => $text('buttons.start', 'en'), 'url' => '/properties', 'style' => 'primary', 'new_tab' => false, 'action' => 'link', 'video_url' => ''],
                ['enabled' => true, 'label_ar' => $text('buttons.how', 'ar'), 'label_en' => $text('buttons.how', 'en'), 'url' => '/list-your-property', 'style' => 'secondary', 'new_tab' => false, 'action' => 'link', 'video_url' => ''],
            ],
            'scenes' => [
                $scene('workspace', true, 1, $sceneOne),
                $scene('assistant', true, 2, $sceneTwo, ['enabled' => true, 'mobile' => true]),
                $scene('insights', false, 3, $sceneThree, ['enabled' => true, 'mobile' => true]),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $stored = Cache::rememberForever(self::CACHE_KEY, function (): array {
            $json = DB::table('settings')->where('key', 'hero')->value('value');

            return $json ? (json_decode($json, true) ?: []) : [];
        });

        return array_replace_recursive($this->defaults(), $stored);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function save(array $values, User $actor, string $action = 'hero.updated'): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'hero'], [
            'value' => json_encode($values), 'updated_by' => $actor->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Cache::forget(self::CACHE_KEY);
        $this->audit->record($action, metadata: ['scenes' => collect($values['scenes'] ?? [])->where('enabled', true)->pluck('key')->all()], actor: $actor);
    }

    /** Back to the supplied artwork and text; uploaded files stay in the library. */
    public function reset(User $actor): void
    {
        $this->save($this->defaults(), $actor, 'hero.reset');
    }

    /** Puts one scene back to its recommended settings; the other scenes and shared settings stay. */
    public function resetScene(int $index, User $actor): void
    {
        $settings = $this->all();
        $settings['scenes'][$index] = $this->defaults()['scenes'][$index];
        $this->save($settings, $actor, 'hero.scene_reset');
    }

    /**
     * Every picture staff can choose: the supplied artwork, then uploads.
     *
     * @return list<array{value: string, label: string, url: string}>
     */
    public function library(): array
    {
        $items = [];
        foreach (array_keys(self::BUILTIN) as $name) {
            $items[] = ['value' => 'builtin:'.$name, 'label' => $name, 'url' => asset('hero/web/'.self::builtinFile($name))];
        }
        foreach (Storage::disk('media')->files(self::UPLOAD_FOLDER) as $path) {
            $file = basename($path);
            if (self::isUploadName($file)) {
                $items[] = ['value' => 'upload:'.$file, 'label' => $file, 'url' => route('media.hero', $file)];
            }
        }

        return $items;
    }

    /** @return list<string> */
    public function libraryValues(): array
    {
        return array_column($this->library(), 'value');
    }

    /**
     * Keeps an uploaded picture in the library; its size is recorded once, here. Foreground
     * pictures are cropped to their visible pixels first, like the supplied artwork, so the
     * width set in admin is the width of the object itself, not of its transparent margins.
     *
     * @return array{reference: string, name: string, size: array{0: int, 1: int}}
     */
    public function storeUpload(UploadedFile $file, bool $trim = true): array
    {
        $extension = $file->guessExtension() === 'jpeg' ? 'jpg' : $file->guessExtension();
        $name = Str::lower(Str::random(16)).'.'.$extension;
        $contents = $file->getContent();
        if ($trim && in_array($extension, ['png', 'webp'], true)) {
            $contents = self::trimTransparentMargins($contents, $extension) ?? $contents;
        }
        Storage::disk('media')->put(self::UPLOAD_FOLDER.'/'.$name, $contents);
        $size = @getimagesizefromstring($contents) ?: [1200, 800];

        return ['reference' => 'upload:'.$name, 'name' => $name, 'size' => [(int) $size[0], (int) $size[1]]];
    }

    /**
     * Crops fully transparent margins (keeping 1% padding), or returns null when there is
     * nothing to crop or the image cannot be read.
     */
    public static function trimTransparentMargins(string $contents, string $extension): ?string
    {
        $image = @imagecreatefromstring($contents);
        if (! $image) {
            return null;
        }
        // A palette PNG keeps transparency in its palette; work on full colour to read it per pixel.
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        $width = imagesx($image);
        $height = imagesy($image);
        // GD alpha runs from 0 (opaque) to 127 (transparent); faint noise counts as transparent.
        $visible = fn (int $x, int $y): bool => ((imagecolorat($image, $x, $y) >> 24) & 0x7F) < 120;
        $rowHas = function (int $y) use ($width, $visible): bool {
            for ($x = 0; $x < $width; $x++) {
                if ($visible($x, $y)) {
                    return true;
                }
            }

            return false;
        };
        $columnHas = function (int $x, int $top, int $bottom) use ($visible): bool {
            for ($y = $top; $y <= $bottom; $y++) {
                if ($visible($x, $y)) {
                    return true;
                }
            }

            return false;
        };

        $top = 0;
        while ($top < $height && ! $rowHas($top)) {
            $top++;
        }
        if ($top === $height) {
            return null;
        }
        $bottom = $height - 1;
        while ($bottom > $top && ! $rowHas($bottom)) {
            $bottom--;
        }
        $left = 0;
        while ($left < $width - 1 && ! $columnHas($left, $top, $bottom)) {
            $left++;
        }
        $right = $width - 1;
        while ($right > $left && ! $columnHas($right, $top, $bottom)) {
            $right--;
        }

        $pad = (int) round(max($width, $height) * 0.01);
        $box = ['x' => max($left - $pad, 0), 'y' => max($top - $pad, 0)];
        $box['width'] = min($right + $pad, $width - 1) - $box['x'] + 1;
        $box['height'] = min($bottom + $pad, $height - 1) - $box['y'] + 1;
        if ($box['width'] >= $width && $box['height'] >= $height) {
            return null;
        }

        $cropped = imagecrop($image, $box);
        if (! $cropped) {
            return null;
        }
        imagealphablending($cropped, false);
        imagesavealpha($cropped, true);
        ob_start();
        $extension === 'webp' ? imagewebp($cropped, null, 90) : imagepng($cropped);

        return ob_get_clean() ?: null;
    }

    /** The background ships in several widths; the largest is its main file. */
    private static function builtinFile(string $name): string
    {
        return $name === 'background' ? 'background-'.max(self::BACKGROUND_WIDTHS).'.webp' : $name.'.webp';
    }

    public static function isUploadName(string $file): bool
    {
        return (bool) preg_match('/^[a-z0-9]{16}\.(png|webp|jpg)$/D', $file);
    }

    /**
     * A picture's address and size, or null when its file is missing.
     *
     * @return array{url: string, width: int, height: int, srcset: ?string}|null
     */
    public function resolve(?string $reference): ?array
    {
        if (! $reference) {
            return null;
        }
        [$kind, $name] = array_pad(explode(':', $reference, 2), 2, '');

        if ($kind === 'builtin' && isset(self::BUILTIN[$name])) {
            if (! is_file(public_path('hero/web/'.self::builtinFile($name)))) {
                return null;
            }
            [$width, $height] = self::BUILTIN[$name];
            // The background in three widths; a scene picture also in half and three-quarter width
            // (name-sm.webp, name-md.webp), so phones download no more than they show.
            $small = $name !== 'background' && is_file(public_path("hero/web/{$name}-sm.webp"));
            $medium = $small && is_file(public_path("hero/web/{$name}-md.webp"));
            $srcset = match (true) {
                $name === 'background' => implode(', ', array_map(fn (int $w): string => asset("hero/web/background-{$w}.webp")." {$w}w", self::BACKGROUND_WIDTHS)),
                $small => implode(', ', array_filter([
                    asset("hero/web/{$name}-sm.webp").' '.intdiv($width, 2).'w',
                    $medium ? asset("hero/web/{$name}-md.webp").' '.(int) round($width * 0.75).'w' : null,
                    asset('hero/web/'.self::builtinFile($name))." {$width}w",
                ])),
                default => null,
            };

            return ['url' => asset('hero/web/'.self::builtinFile($name)), 'width' => $width, 'height' => $height, 'srcset' => $srcset];
        }

        if ($kind === 'upload' && self::isUploadName($name)) {
            $path = self::UPLOAD_FOLDER.'/'.$name;
            $disk = Storage::disk('media');
            if (! $disk->exists($path)) {
                return null;
            }
            $size = $this->all()['uploads'][$name] ?? [1200, 800];

            return ['url' => route('media.hero', $name), 'width' => (int) $size[0], 'height' => (int) $size[1], 'srcset' => null];
        }

        return null;
    }

    /**
     * What the homepage draws, in one language: enabled scenes with text, in order, and
     * only the pictures whose files exist. Null when the hero is off or has no scene.
     *
     * @return array<string, mixed>|null
     */
    public function forPage(string $locale): ?array
    {
        $settings = $this->all();
        if (! $settings['enabled']) {
            return null;
        }
        $suffix = $locale === 'ar' ? 'ar' : 'en';

        $scenes = collect($settings['scenes'])
            ->filter(fn (array $scene): bool => $scene['enabled'] && filled($scene['title_'.$suffix]))
            ->sortBy('order')
            ->map(fn (array $scene): array => [
                'key' => $scene['key'],
                'title' => $scene['title_'.$suffix],
                'description' => $scene['description_'.$suffix],
                'descent' => $scene['descent'],
                'elements' => collect($scene['elements'])
                    ->map(fn (array $element): ?array => ($image = $this->resolve($element['asset'])) ? [...$element, 'image' => $image, 'duration' => (int) ($element['enter_duration'] ?? self::ENTRANCES[$element['enter']] ?? 600)] : null)
                    ->filter()->sortBy('z')->values()->all(),
            ])
            ->values()->all();

        if ($scenes === []) {
            return null;
        }

        return [
            'scenes' => $scenes,
            'background' => $this->resolve($settings['background']),
            'animations' => (bool) $settings['animations'],
            'autoplay' => (bool) $settings['autoplay'],
            'show_scene_buttons' => (bool) $settings['show_scene_buttons'],
            'show_pause_button' => (bool) $settings['show_pause_button'],
            'duration' => (int) $settings['duration'],
            'position' => ['desktop' => [$settings['bg_desktop_x'], $settings['bg_desktop_y']], 'mobile' => [$settings['bg_mobile_x'], $settings['bg_mobile_y']]],
            'overlay' => ['color' => $settings['colors']['overlay'], 'opacity' => $settings['overlay_opacity'] / 100],
            'colors' => $settings['colors'],
            'buttons' => collect($settings['buttons'])->filter(fn (array $button): bool => $button['enabled'] && filled($button['label_'.$suffix]))
                ->map(fn (array $button): array => ['label' => $button['label_'.$suffix], 'url' => $button['url'], 'style' => $button['style'], 'new_tab' => (bool) $button['new_tab'],
                    // A button can open a YouTube video over the page instead of following its link.
                    'video' => ($button['action'] ?? 'link') === 'video' ? self::youtubeId((string) ($button['video_url'] ?? '')) : null])
                ->values()->all(),
        ];
    }

    /** The video id of a YouTube address (watch, youtu.be, shorts or embed), or null. */
    public static function youtubeId(string $url): ?string
    {
        return preg_match('~^https://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|embed/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~', trim($url), $match) === 1 ? $match[1] : null;
    }
}
