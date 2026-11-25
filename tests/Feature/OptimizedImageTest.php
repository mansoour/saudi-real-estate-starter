<?php

namespace Tests\Feature;

use App\Support\OptimizedImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OptimizedImageTest extends TestCase
{
    use RefreshDatabase;

    /** A PNG of random pixels, heavy enough to be optimized. */
    private function noisyPng(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        for ($y = 0; $y < $height; $y += 2) {
            for ($x = 0; $x < $width; $x += 2) {
                imagefilledrectangle($image, $x, $y, $x + 1, $y + 1, random_int(0, 0xFFFFFF));
            }
        }
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    public function test_a_heavy_picture_is_served_as_a_smaller_webp_to_browsers_that_accept_it(): void
    {
        Storage::fake('media');
        $original = $this->noisyPng(1800, 300);
        Storage::disk('media')->put('hero/abcdefgh12345678.png', $original);

        $webp = $this->get('/media/hero/abcdefgh12345678.png', ['Accept' => 'image/avif,image/webp,*/*'])
            ->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('Vary', 'Accept');
        $contents = $webp->streamedContent();
        $this->assertLessThan(strlen($original), strlen($contents));
        $this->assertSame(OptimizedImage::MAX_WIDTH, getimagesizefromstring($contents)[0]);

        // Other browsers get the original, which is never changed.
        $this->get('/media/hero/abcdefgh12345678.png', ['Accept' => 'image/png,*/*'])
            ->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame($original, Storage::disk('media')->get('hero/abcdefgh12345678.png'));
    }

    public function test_transparent_areas_stay_transparent_in_the_lighter_copy(): void
    {
        Storage::fake('media');
        $image = imagecreatefromstring($this->noisyPng(1800, 300));
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefilledrectangle($image, 0, 0, 200, 299, imagecolorallocatealpha($image, 0, 0, 0, 127));
        ob_start();
        imagepng($image);
        Storage::disk('media')->put('hero/abcdefgh12345678.png', (string) ob_get_clean());

        $copy = imagecreatefromstring($this->get('/media/hero/abcdefgh12345678.png', ['Accept' => 'image/webp'])->streamedContent());

        $this->assertSame(127, (imagecolorat($copy, 5, 150) >> 24) & 0x7F, 'the transparent edge is still fully transparent');
    }

    public function test_a_light_picture_is_served_as_uploaded(): void
    {
        Storage::fake('media');
        Storage::disk('media')->put('hero/abcdefgh12345678.png', $this->noisyPng(40, 40));

        $this->get('/media/hero/abcdefgh12345678.png', ['Accept' => 'image/webp,*/*'])
            ->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame([], Storage::disk('media')->allFiles('variants'));
    }
}
