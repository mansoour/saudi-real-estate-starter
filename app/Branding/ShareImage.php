<?php

namespace App\Branding;

/**
 * The picture shown when a link to the site is shared (WhatsApp, X, LinkedIn…; og:image,
 * 1200×630): the share cover uploaded in Admin → Branding when there is one; else the site's current logo (Admin → Branding, the Arabic one first) centred on the
 * brand's cream with its green and lime bar. Made once per logo and kept with the branding
 * files; its address carries the logo's version, because apps keep a picture by its address
 * and would otherwise go on showing an old logo. Without a logo, the picture shipped with
 * the site.
 */
class ShareImage
{
    public const WIDTH = 1200;

    public const HEIGHT = 630;

    private const BACKGROUND = [251, 246, 236];

    public function __construct(private readonly Branding $branding) {}

    public function url(): string
    {
        // A cover uploaded in Admin → Branding comes first.
        if ($cover = $this->branding->shareUrl()) {
            return $cover;
        }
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
        imagefilledrectangle($canvas, 0, self::HEIGHT - 16, self::WIDTH, self::HEIGHT, imagecolorallocate($canvas, ...self::rgb((string) config('saas.colors.primary'), [9, 79, 51])));
        imagefilledrectangle($canvas, 0, self::HEIGHT - 16, (int) (self::WIDTH * 0.24), self::HEIGHT, imagecolorallocate($canvas, ...self::rgb((string) config('saas.colors.accent'), [205, 170, 113])));

        ob_start();
        imagepng($canvas, null, 6);

        return (string) ob_get_clean();
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $fallback
     * @return array{0: int, 1: int, 2: int}
     */
    private static function rgb(string $hex, array $fallback): array
    {
        return preg_match('/^#?([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', $hex, $m) ? [hexdec($m[1]), hexdec($m[2]), hexdec($m[3])] : $fallback;
    }
}
