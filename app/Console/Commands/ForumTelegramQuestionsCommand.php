<?php

namespace App\Console\Commands;

use App\Services\Community\ChatQuestions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('saas:chat-questions')]
#[Description('Move chat questions (Telegram, WhatsApp, the app) to the forums once answered by staff, rated helpful or a day old, as set in Settings → Community')]
class ForumTelegramQuestionsCommand extends Command
{
    /**
     * Questions rated helpful, or whose day to rate is over, are left out, sent to staff review or
     * published, as each kind is set.
     */
    public function handle(ChatQuestions $questions): int
    {
        $done = $questions->process();
        $this->info("published {$done['published']}, review {$done['review']}, skipped {$done['skipped']}");

        return self::SUCCESS;
    }
}
