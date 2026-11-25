<?php

namespace App\Console\Commands;

use App\Jobs\PublishSocialPost;
use App\Models\SocialPost;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('saas:studio-publish')]
#[Description('Send the Studio posts whose time has come (runs every minute)')]
class PublishStudioPostsCommand extends Command
{
    public function handle(): int
    {
        $due = SocialPost::query()->where('status', 'scheduled')->where('scheduled_at', '<=', now())->pluck('id');
        $due->each(fn (int $id) => PublishSocialPost::dispatch($id));
        $this->line($due->count().' due.');

        return self::SUCCESS;
    }
}
