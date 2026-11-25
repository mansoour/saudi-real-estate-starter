<?php

namespace App\Console\Commands;

use App\Notifications\FollowUps;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('saas:follow-ups')]
#[Description('Send the follow-up emails switched on in Admin → Settings → Follow-ups (unconfirmed email, unfinished start, trials, ended plans, members away)')]
class SendFollowUpsCommand extends Command
{
    public function handle(FollowUps $followUps): int
    {
        foreach ($followUps->run() as $kind => $count) {
            $this->line("{$kind}: {$count}");
        }

        return self::SUCCESS;
    }
}
