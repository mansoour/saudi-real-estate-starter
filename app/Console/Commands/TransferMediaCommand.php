<?php

namespace App\Console\Commands;

use App\Support\CloudStorage;
use App\Support\MediaTransfer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('saas:transfer-media {places?* : uploads, blog, design, studio (all when left out)} {--to-server : Copy from R2 back to this server}')]
#[Description('Copy member uploads or site pictures to Cloudflare R2, or back to this server')]
class TransferMediaCommand extends Command
{
    public function handle(CloudStorage $cloud, MediaTransfer $transfer): int
    {
        if (! $cloud->ready()) {
            $this->error('Cloudflare R2 is not set up: add the account ID and bucket (Settings → File storage) and the keys (Integrations → Storage).');

            return self::FAILURE;
        }

        $copyable = array_values(array_diff(CloudStorage::PLACES, ['backups']));
        $places = $this->argument('places') ?: $copyable;
        if ($unknown = array_diff($places, $copyable)) {
            $this->error('Unknown: '.implode(', ', $unknown).'. Choose from '.implode(', ', $copyable).'.');

            return self::FAILURE;
        }

        $failed = 0;
        foreach ($places as $place) {
            $status = $transfer->run($place, $this->option('to-server') ? MediaTransfer::TO_SERVER : MediaTransfer::TO_R2);
            $failed += $status['failed'];
            $this->info("{$place}: copied {$status['copied']}, already there {$status['skipped']}, failed {$status['failed']}.");
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
