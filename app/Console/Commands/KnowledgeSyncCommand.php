<?php

namespace App\Console\Commands;

use App\Services\Knowledge\KnowledgeIndex;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('saas:knowledge-sync')]
#[Description('Bring the chat assistants\' knowledge base up to date with every source, and embed what is new (ADR-016)')]
class KnowledgeSyncCommand extends Command
{
    public function handle(KnowledgeIndex $index): int
    {
        $result = $index->syncAll(fn (string $type, int $count) => $this->line("  {$type}: {$count}"));
        $this->info("Chunks: {$result['chunks']}; sources changed: {$result['changed']}; embedded now: {$result['embedded']}.");

        return self::SUCCESS;
    }
}
