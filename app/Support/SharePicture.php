<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Link-preview pictures (og:image) cut from a stored photo: 1200 × 630 JPEG, cropped to fill,
 * because WhatsApp and other apps show a wide JPEG reliably and not always a WebP. Each one is
 * made once and kept on the media disk under share/, keyed by the photo's path, so a new photo
 * gets a new picture and a new address.
 */
class SharePicture
{
    public const WIDTH = 1200;

    public const HEIGHT = 630;

    private const KEPT = 'share/';

    /** The picture's address version for a photo: changes when the photo does. */
    public static function version(string $path): string
    {
        return substr(md5($path), 0, 10);
    }

    /** The JPEG for a photo on $disk, made the first time; null when it cannot be read. */
    public function jpeg(Filesystem $disk, string $path, int $width = self::WIDTH, int $height = self::HEIGHT): ?string
    {
        $kept = self::KEPT.self::version($path)."-{$width}x{$height}.jpg";
        $media = Storage::disk('media');
        if ($media->exists($kept)) {
            return $media->get($kept);
        }
        if (! $disk->exists($path) || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $jpeg = self::cover((string) $disk->get($path), $width, $height);
        if ($jpeg !== null) {
            $media->put($kept, $jpeg);
        }

        return $jpeg;
    }

    /** $bytes cropped from its centre to fill $width × $height, as a JPEG. */
    public static function cover(string $bytes, int $width, int $height): ?string
    {
        $source = @imagecreatefromstring($bytes);
        if (! $source) {
            return null;
        }
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $scale = max($width / $sourceWidth, $height / $sourceHeight);
        $cropWidth = (int) round($width / $scale);
        $cropHeight = (int) round($height / $scale);

        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, (int) (($sourceWidth - $cropWidth) / 2), (int) (($sourceHeight - $cropHeight) / 2), $width, $height, $cropWidth, $cropHeight);

        ob_start();
        imagejpeg($canvas, null, 84);

        return (string) ob_get_clean();
    }
}
