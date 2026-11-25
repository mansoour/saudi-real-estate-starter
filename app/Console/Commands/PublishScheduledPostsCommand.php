<?php

namespace App\Console\Commands;

use App\Services\Blog\PublishingSchedule;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('saas:schedule-blog-posts')]
#[Description('Give today\'s share of the AI-drafted articles their publish times (when auto-publishing is on in Admin → Settings → Blog)')]
class PublishScheduledPostsCommand extends Command
{
    public function handle(PublishingSchedule $schedule): int
    {
        if (! $schedule->enabled()) {
            $this->info('Auto-publishing is off.');

            return self::SUCCESS;
        }

        foreach ($scheduled = $schedule->scheduleToday() as $post) {
            $this->line($post->published_at->timezone(config('saas.business_timezone'))->format('H:i')." #{$post->id} ({$post->locale})");
        }

        $this->info("Scheduled today: {$scheduled->count()}; still waiting: {$schedule->waiting()}.");

        return self::SUCCESS;
    }
}
