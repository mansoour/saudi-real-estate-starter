<?php

namespace App\Console\Commands;

use App\Support\OptimizedImage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('saas:optimize-media')]
#[Description('Make the lighter WebP copies of uploaded pictures now, instead of on their first view (originals are kept)')]
class OptimizeMediaCommand extends Command
{
    public function handle(OptimizedImage $images): int
    {
        $disk = Storage::disk('media');
        $made = 0;
        $kept = 0;

        foreach ($disk->allFiles() as $path) {
            if (str_starts_with($path, 'variants/') || ! preg_match('/\.(png|jpe?g)$/i', $path)) {
                continue;
            }

            $images->variant($disk, $path) !== null ? $made++ : $kept++;
        }

        $this->info("{$made} pictures have a lighter copy; {$kept} are served as uploaded (already light).");

        return self::SUCCESS;
    }
}
