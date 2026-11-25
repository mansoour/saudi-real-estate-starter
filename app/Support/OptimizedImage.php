<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Serves an uploaded picture as a lighter WebP copy when the browser accepts WebP: at most
 * MAX_WIDTH pixels wide, made once and kept next to the original (variants/…), which is
 * never changed. Small pictures, other formats, and copies that would not be lighter are
 * served as uploaded.
 */
class OptimizedImage
{
    public const MAX_WIDTH = 1400;

    /** Pictures lighter than this are served as they are. */
    private const MIN_BYTES = 80 * 1024;

    private const QUALITY = 80;

    /** Raised when the way copies are made changes, so every copy is made again (2: transparency kept). */
    private const VERSION = 2;

    /**
     * @param  array<string, string>  $headers
     * @param  int|null  $maxWidth  narrower than MAX_WIDTH for pictures always shown small (a logo): any picture larger is then converted
     */
    public function response(Filesystem $disk, string $path, array $headers, ?int $maxWidth = null): Response
    {
        /** @var FilesystemAdapter $disk */
        $variant = $this->variant($disk, $path, $maxWidth);

        if ($variant === null) {
            return $disk->response($path, null, $headers);
        }

        // The same address gives WebP or the original by what the browser accepts.
        $headers['Vary'] = 'Accept';

        if (! str_contains((string) request()->header('Accept'), 'image/webp')) {
            return $disk->response($path, null, $headers);
        }

        return $disk->response($variant, null, ['Content-Type' => 'image/webp'] + $headers);
    }

    /** The lighter copy's path, made on first request; null when the original is served. */
    public function variant(Filesystem $disk, string $path, ?int $maxWidth = null): ?string
    {
        $width = min($maxWidth ?? self::MAX_WIDTH, self::MAX_WIDTH);

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        // A WebP picture is only made narrower (shown small); PNG and JPEG are also converted.
        if (! (in_array($extension, ['png', 'jpg', 'jpeg'], true) || ($extension === 'webp' && $maxWidth !== null)) || ! function_exists('imagewebp')) {
            return null;
        }

        try {
            // A replaced picture (same path), or new copy settings, make a new copy.
            $key = sha1($path.'|'.$disk->lastModified($path).'|'.$width.'|'.self::QUALITY.'|'.self::VERSION);
        } catch (Throwable) {
            return null;
        }

        $variant = Cache::rememberForever('media.variant.'.$key, function () use ($disk, $path, $key, $width, $maxWidth): string {
            $target = 'variants/'.$key.'.webp';

            return $disk->exists($target) || $this->make($disk, $path, $target, $width, $maxWidth === null ? self::MIN_BYTES : 0) ? $target : '';
        });

        return $variant === '' ? null : $variant;
    }

    private function make(Filesystem $disk, string $path, string $target, int $width, int $minBytes): bool
    {
        try {
            $original = (string) $disk->get($path);
            if (strlen($original) < $minBytes || ! ($image = @imagecreatefromstring($original))) {
                return false;
            }

            imagepalettetotruecolor($image);
            $image = $this->resized($image, $width);

            ob_start();
            imagewebp($image, null, self::QUALITY);
            $webp = (string) ob_get_clean();

            if ($webp === '' || strlen($webp) >= strlen($original)) {
                return false;
            }

            return $disk->put($target, $webp);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * At most $maxWidth wide, on a fully transparent canvas so transparent areas and soft
     * edges stay as they are (imagescale mixed transparent black into them).
     */
    private function resized(\GdImage $image, int $maxWidth): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        [$newWidth, $newHeight] = $width > $maxWidth ? [$maxWidth, (int) round($height * $maxWidth / $width)] : [$width, $height];

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 255, 255, 255, 127));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $canvas;
    }
}
