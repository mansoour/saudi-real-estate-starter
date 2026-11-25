<?php

namespace App\Branding;

/**
 * The picture shown when a link to the site is shared (WhatsApp, X, LinkedIn…; og:image,
 * 1200×630): the site's current logo (Admin → Branding, the Arabic one first) centred on the
 * brand's cream with its green and lime bar. Made once per logo and kept with the branding
 * files; its address carries the logo's version, because apps keep a picture by its address
 * and would otherwise go on showing an old logo. Without a logo, the picture shipped with
 * the site.
 */
class ShareImage
{
    public const WIDTH = 1200;

    public const HEIGHT = 630;

    private const BACKGROUND = [248, 250, 252];

    private const PRIMARY = [79, 70, 229];

    private const ACCENT = [14, 165, 233];

    public function __construct(private readonly Branding $branding) {}

    public function url(): string
    {
        $version = $this->version();

        return $version ? route('branding.share-image', ['v' => $version]) : asset('images/share/share.png');
    }

    /** The PNG for the current logo, made and kept the first time; null without a usable logo. */
    public function png(): ?string
    {
        $logo = $this->logoPath();
        if (! $logo || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $kept = 'branding/share-'.$this->version().'.png';
        $disk = Branding::disk();
        if ($disk->exists($kept)) {
            return $disk->get($kept);
        }

        $png = $this->render((string) $disk->get($logo));
        if ($png !== null) {
            $disk->put($kept, $png);
        }

        return $png;
    }

    /** Changes with the logo file, so a new logo gets a new address. */
    private function version(): ?string
    {
        $logo = $this->logoPath();

        return $logo ? substr(md5($logo), 0, 10) : null;
    }

    private function logoPath(): ?string
    {
        return $this->branding->path('logo') ?? $this->branding->path('logo_en');
    }

    private function render(string $logoBytes): ?string
    {
        $logo = @imagecreatefromstring($logoBytes);
        if (! $logo) {
            return null;
        }

        $canvas = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, ...self::BACKGROUND));

        // The logo as large as fits a calm frame: at most 62% of the width and 46% of the height.
        $width = imagesx($logo);
        $height = imagesy($logo);
        $scale = min(self::WIDTH * 0.62 / $width, self::HEIGHT * 0.46 / $height);
        $drawWidth = (int) round($width * $scale);
        $drawHeight = (int) round($height * $scale);
        imagealphablending($canvas, true);
        imagecopyresampled($canvas, $logo, (int) ((self::WIDTH - $drawWidth) / 2), (int) ((self::HEIGHT - 24 - $drawHeight) / 2), 0, 0, $drawWidth, $drawHeight, $width, $height);

        // The brand's bar along the bottom: an accent start, then the primary colour.
        imagefilledrectangle($canvas, 0, self::HEIGHT - 16, self::WIDTH, self::HEIGHT, imagecolorallocate($canvas, ...self::PRIMARY));
        imagefilledrectangle($canvas, 0, self::HEIGHT - 16, (int) (self::WIDTH * 0.24), self::HEIGHT, imagecolorallocate($canvas, ...self::ACCENT));

        ob_start();
        imagepng($canvas, null, 6);

        return (string) ob_get_clean();
    }
}
