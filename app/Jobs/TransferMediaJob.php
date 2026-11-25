<?php

namespace App\Jobs;

use App\Support\MediaTransfer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Copies one kind of file to or from Cloudflare R2 after it is switched under Integrations →
 * Storage. Copies of the same kind run one after the other (switched to R2 and straight back,
 * the copy back waits for the first to finish instead of being dropped).
 */
class TransferMediaJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    /** Waiting for an earlier copy of the same kind counts as a try. */
    public int $tries = 60;

    public function __construct(public string $place, public string $direction = MediaTransfer::TO_R2) {}

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("media-transfer-{$this->place}"))->releaseAfter(60)->expireAfter($this->timeout + 60)];
    }

    public function handle(MediaTransfer $transfer): void
    {
        $transfer->run($this->place, $this->direction);
    }
}
