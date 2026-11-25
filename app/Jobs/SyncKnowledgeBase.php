<?php

namespace App\Jobs;

use App\Services\Knowledge\KnowledgeIndex;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * The whole knowledge base brought up to date, when staff ask for it (Admin → Knowledge →
 * Sources); one run at a time (ADR-016).
 */
class SyncKnowledgeBase implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 1800;

    public int $tries = 1;

    public function handle(KnowledgeIndex $index): void
    {
        $index->syncAll();
    }
}
