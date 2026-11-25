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
 * A source of the knowledge base changed (a page, a question, a post…): its
 * chunks are built again off the request, once however often it is saved meanwhile (ADR-016).
 */
class IndexKnowledgeSource implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 120;

    public function __construct(public readonly string $type, public readonly string $key) {}

    public function uniqueId(): string
    {
        return $this->type.':'.$this->key;
    }

    public function handle(KnowledgeIndex $index): void
    {
        $index->sync($this->type, $this->key);
    }
}
