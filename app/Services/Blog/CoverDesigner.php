<?php

namespace App\Services\Blog;

use App\Branding\Branding;
use App\Branding\Styling;
use GdImage;
use Throwable;

/**
 * The blog's cover template: a picture framed with rounded corners on the site's light
 * background, curves in the primary colour with an accent line in two corners, the site's
 * logo (Admin -> Branding) in the top curve and an optional second logo on a white card.
 * Without a picture the frame holds a primary-colour background with the logo larger.
 * Drawn at twice the size and scaled down, so curves and edges come out smooth.
 */
class CoverDesigner
{
    public const WIDTH = 1672;

    public const HEIGHT = 941;

    /** Photos narrower than this would look soft as a cover. */
    public const PHOTO_MIN_WIDTH = 600;

    /** Logos shorter than this (site icons) are left off. */
    private const LOGO_MIN_HEIGHT = 64;

    private const SCALE = 2;

    private const FRAME = 22;

    private const RADIUS = 46;

    /** @var array{0: int, 1: int, 2: int} The primary colour (curves, background). */
    private array $primary = [0x4F, 0x46, 0xE5];

    /** @var array{0: int, 1: int, 2: int} The primary colour, darker (shading). */
    private array $primaryDark = [0x37, 0x30, 0xA3];

    /** @var array{0: int, 1: int, 2: int} The page background (frame). */
    private array $paper = [0xF8, 0xFA, 0xFC];

    /** @var array{0: int, 1: int, 2: int} The accent colour (the corner lines). */
    private array $accent = [0x0E, 0xA5, 0xE9];

    public function __construct(private readonly Styling $styling, private readonly Branding $branding) {}

    /** File types a cover can be written as. */
    public const FORMATS = ['webp', 'png', 'jpg'];

    private int $width = self::WIDTH;

    private int $height = self::HEIGHT;

    /**
     * A cover in the same template from any picture (and optional logo), at a chosen size and
     * file type: Admin → Cover studio.
     */
    public function design(?GdImage $photo, ?GdImage $logo, string $locale, int $width = self::WIDTH, int $height = self::HEIGHT, string $format = 'webp'): ?string
    {
        $this->width = $width;
        $this->height = $height;
        // Drawn at twice the size: a tall cover with a large photo needs more than PHP's usual 128 MB.
        if ((int) ini_get('memory_limit') > 0 && (int) ini_get('memory_limit') < 512 && str_ends_with(strtoupper((string) ini_get('memory_limit')), 'M')) {
            ini_set('memory_limit', '512M');
        }

        $this->useSiteColours();

        try {
            $s = self::SCALE;
            $canvas = imagecreatetruecolor($this->width * $s, $this->height * $s);
            imagealphablending($canvas, true);
            imagefill($canvas, 0, 0, $this->color($canvas, $this->paper));

            $this->background($canvas, $photo);
            $this->curves($canvas);
            $this->frame($canvas);
            $this->lines($canvas);
            $this->siteLogo($canvas, $locale);
            if ($logo) {
                $this->logoCard($canvas, $logo, large: ! $photo);
            }

            $cover = imagecreatetruecolor($this->width, $this->height);
            imagecopyresampled($cover, $canvas, 0, 0, 0, 0, $this->width, $this->height, $this->width * $s, $this->height * $s);

            ob_start();
            match ($format) {
                'png' => imagepng($cover, null, 6),
                'jpg' => imagejpeg($cover, null, 88),
                default => imagewebp($cover, null, 84),
            };

            return (string) ob_get_clean();
        } catch (Throwable) {
            return null;
        }
    }

    /** The photo, cropped to fill the frame; or a primary-colour background when there is none. */
    private function background(GdImage $canvas, ?GdImage $photo): void
    {
        $s = self::SCALE;
        $x = self::FRAME * $s;
        $w = ($this->width - 2 * self::FRAME) * $s;
        $h = ($this->height - 2 * self::FRAME) * $s;

        if ($photo) {
            $sw = imagesx($photo);
            $sh = imagesy($photo);
            $ratio = $w / $h;
            [$cw, $ch] = $sw / $sh > $ratio ? [(int) round($sh * $ratio), $sh] : [$sw, (int) round($sw / $ratio)];
            // A little above the middle: buildings matter more than the ground in front of them.
            $cy = (int) max(0, min($sh - $ch, ($sh - $ch) * 0.4));
            imagecopyresampled($canvas, $photo, $x, $x, (int) (($sw - $cw) / 2), $cy, $w, $h, $cw, $ch);

            return;
        }

        // Forest, a little darker towards the bottom right, with faint lime rings.
        for ($i = 0; $i < $h; $i += 2) {
            $t = $i / $h;
            $color = array_map(fn (int $a, int $b) => (int) round($a + ($b - $a) * $t), $this->primary, $this->primaryDark);
            imagefilledrectangle($canvas, $x, $x + $i, $x + $w, $x + $i + 1, $this->color($canvas, $color));
        }
        imagesetthickness($canvas, 3 * $s);
        foreach ([[0.18, 0.78, 520], [0.18, 0.78, 760], [0.86, 0.2, 440]] as [$fx, $fy, $r]) {
            imagearc($canvas, (int) ($x + $w * $fx), (int) ($x + $h * $fy), $r * $s, $r * $s, 0, 360, $this->color($canvas, $this->accent, 112));
        }
        imagesetthickness($canvas, 1);
    }

    /** The two curved shapes, in the top left and (turned around) the bottom right. */
    private function curves(GdImage $canvas): void
    {
        $shape = $this->color($canvas, $this->primary);
        foreach ([false, true] as $turned) {
            $points = [...$this->point(0, 0, $turned), ...$this->curve(-12, $turned)];
            imagefilledpolygon($canvas, $points, $shape);
        }
    }

    /** The lime lines along the shapes' edges, running out over the ivory frame. */
    private function lines(GdImage $canvas): void
    {
        $lime = $this->color($canvas, $this->accent);
        $radius = (int) round(2.6 * self::SCALE);
        foreach ([false, true] as $turned) {
            $points = $this->curve(0, $turned, 400);
            for ($i = 0; $i < count($points); $i += 2) {
                imagefilledellipse($canvas, $points[$i], $points[$i + 1], $radius * 2, $radius * 2, $lime);
            }
        }
    }

    /**
     * Points along the curve from the top edge to the left edge (or turned around), shifted
     * by $offset pixels towards the corner.
     *
     * @return list<int>
     */
    private function curve(int $offset, bool $turned, int $steps = 160): array
    {
        [$p0, $p1, $p2, $p3] = [[418, 0], [385, 108], [130, 64], [0, 208]];
        $points = [];
        for ($i = 0; $i <= $steps; $i++) {
            $t = $i / $steps;
            $u = 1 - $t;
            $x = $u ** 3 * $p0[0] + 3 * $u ** 2 * $t * $p1[0] + 3 * $u * $t ** 2 * $p2[0] + $t ** 3 * $p3[0];
            $y = $u ** 3 * $p0[1] + 3 * $u ** 2 * $t * $p1[1] + 3 * $u * $t ** 2 * $p2[1] + $t ** 3 * $p3[1];
            array_push($points, ...$this->point($x + $offset, $y + $offset, $turned));
        }

        return $points;
    }

    /**
     * A point of the top-left design, at canvas scale; turned around the centre for the bottom right.
     *
     * @return array{0: int, 1: int}
     */
    private function point(float $x, float $y, bool $turned): array
    {
        $s = self::SCALE;

        return $turned ? [(int) round(($this->width - $x) * $s), (int) round(($this->height - $y) * $s)] : [(int) round($x * $s), (int) round($y * $s)];
    }

    /** Ivory around the picture, with rounded corners. */
    private function frame(GdImage $canvas): void
    {
        $s = self::SCALE;
        $ivory = $this->color($canvas, $this->paper);
        [$w, $h, $f, $r] = [$this->width * $s, $this->height * $s, self::FRAME * $s, self::RADIUS * $s];

        imagefilledrectangle($canvas, 0, 0, $w, $f - 1, $ivory);
        imagefilledrectangle($canvas, 0, $h - $f, $w, $h, $ivory);
        imagefilledrectangle($canvas, 0, 0, $f - 1, $h, $ivory);
        imagefilledrectangle($canvas, $w - $f, 0, $w, $h, $ivory);

        // Each corner: ivory outside the quarter circle.
        foreach ([[$f, $f, 1, 1], [$w - $f - 1, $f, -1, 1], [$f, $h - $f - 1, 1, -1], [$w - $f - 1, $h - $f - 1, -1, -1]] as [$cx, $cy, $dx, $dy]) {
            for ($i = 0; $i < $r; $i++) {
                for ($j = 0; $j < $r; $j++) {
                    if (($r - $i) ** 2 + ($r - $j) ** 2 > $r ** 2) {
                        imagesetpixel($canvas, $cx + $dx * $i, $cy + $dy * $j, $ivory);
                    }
                }
            }
        }
    }

    /** The site's logo (Admin -> Branding) inside the top curve, when it is a PNG, JPEG or WebP. */
    private function siteLogo(GdImage $canvas, string $locale): void
    {
        $path = $locale === 'en' && $this->branding->path('logo_en') ? $this->branding->path('logo_en') : $this->branding->path('logo');
        if (! $path || ! Branding::disk()->exists($path)) {
            return;
        }
        $logo = @imagecreatefromstring((string) Branding::disk()->get($path));
        if (! $logo) {
            return;
        }
        imagepalettetotruecolor($logo);
        $s = self::SCALE;
        // Small enough to sit inside the top curve with room to spare (its edge runs near y=90 at x=180).
        $height = 36 * $s;
        $width = min((int) round(imagesx($logo) * $height / imagesy($logo)), 320 * $s);
        imagecopyresampled($canvas, $logo, 48 * $s, 34 * $s, 0, 0, $width, $height, imagesx($logo), imagesy($logo));
    }

    /** The colours saved in Admin -> Branding -> Colours. */
    private function useSiteColours(): void
    {
        $colours = $this->styling->all()['light'];
        $this->primary = self::rgb($colours['primary'] ?? null) ?? $this->primary;
        $this->primaryDark = array_map(fn (int $channel) => (int) round($channel * 0.7), $this->primary);
        $this->paper = self::rgb($colours['cream'] ?? null) ?? $this->paper;
        $this->accent = self::rgb($colours['accent'] ?? null) ?? $this->accent;
    }

    /**
     * @return array{0: int, 1: int, 2: int}|null
     */
    private static function rgb(?string $hex): ?array
    {
        if (! is_string($hex) || ! preg_match('/^#([0-9a-fA-F]{2})([0-9a-fA-F]{2})([0-9a-fA-F]{2})$/', $hex, $m)) {
            return null;
        }

        return [hexdec($m[1]), hexdec($m[2]), hexdec($m[3])];
    }

    /** A second logo on a white card: in the top right, or large in the middle without a photo. */
    private function logoCard(GdImage $canvas, GdImage $logo, bool $large): void
    {
        $s = self::SCALE;
        // Never more than a little larger than the file, so the logo stays sharp; on narrower
        // covers (square, story) the card shrinks with the width.
        $fit = min(1, $this->width / self::WIDTH);
        $maxHeight = min((int) (($large ? 300 : 140) * $fit), (int) (imagesy($logo) * 1.25));
        $maxWidth = (int) (($large ? 760 : 430) * $fit);
        $scale = min($maxHeight / imagesy($logo), $maxWidth / imagesx($logo));
        $lw = (int) round(imagesx($logo) * $scale);
        $lh = (int) round(imagesy($logo) * $scale);
        $pad = $large ? 48 : 24;
        [$cw, $ch] = [$lw + 2 * $pad, $lh + 2 * $pad];
        [$cx, $cy] = $large ? [(int) (($this->width - $cw) / 2), (int) (($this->height - $ch) / 2)] : [$this->width - 62 - $cw, 62];

        // A soft shadow under the card.
        for ($i = 6; $i >= 1; $i--) {
            $this->roundedRect($canvas, ($cx - $i) * $s, ($cy - $i + 6) * $s, ($cx + $cw + $i) * $s, ($cy + $ch + $i + 6) * $s, (22 + $i) * $s, $this->color($canvas, [0, 0, 0], 122));
        }
        $this->roundedRect($canvas, $cx * $s, $cy * $s, ($cx + $cw) * $s, ($cy + $ch) * $s, 22 * $s, $this->color($canvas, [255, 255, 255]));
        imagecopyresampled($canvas, $logo, ($cx + $pad) * $s, ($cy + $pad) * $s, 0, 0, $lw * $s, $lh * $s, imagesx($logo), imagesy($logo));
    }

    private function roundedRect(GdImage $canvas, int $x1, int $y1, int $x2, int $y2, int $r, int $color): void
    {
        imagefilledrectangle($canvas, $x1 + $r, $y1, $x2 - $r, $y2, $color);
        imagefilledrectangle($canvas, $x1, $y1 + $r, $x1 + $r - 1, $y2 - $r, $color);
        imagefilledrectangle($canvas, $x2 - $r + 1, $y1 + $r, $x2, $y2 - $r, $color);
        foreach ([[$x1 + $r, $y1 + $r, 180], [$x2 - $r, $y1 + $r, 270], [$x1 + $r, $y2 - $r, 90], [$x2 - $r, $y2 - $r, 0]] as [$x, $y, $start]) {
            imagefilledarc($canvas, $x, $y, 2 * $r, 2 * $r, $start, $start + 90, $color, IMG_ARC_PIE);
        }
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    private function color(GdImage $image, array $rgb, int $alpha = 0): int
    {
        return imagecolorallocatealpha($image, $rgb[0], $rgb[1], $rgb[2], $alpha);
    }
}
