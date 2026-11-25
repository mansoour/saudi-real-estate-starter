<?php

namespace App\Console\Commands;

use App\Models\Post;
use App\Models\TelegramBroadcast;
use App\Services\Telegram\TelegramAnnouncer;
use App\Services\Telegram\TelegramBroadcaster;
use App\Services\Telegram\TelegramPostQueue;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('saas:telegram-tick')]
#[Description('Telegram news that comes with time: blog posts going live, and messages and posts staff scheduled')]
class TelegramTickCommand extends Command
{
    public function handle(TelegramAnnouncer $announcer, TelegramBroadcaster $broadcaster, TelegramPostQueue $queue): int
    {
        // Blog posts that went live in the last day; each is posted once per chat.
        $posts = 0;
        Post::query()->published()->where('published_at', '>=', now()->subDay())->each(function (Post $post) use ($announcer, &$posts) {
            $posts += $announcer->announce('blog_post', $post, '', $post->published_at);
        });

        $broadcasts = 0;
        TelegramBroadcast::query()->where('status', TelegramBroadcast::SCHEDULED)->where('send_at', '<=', now())->each(function (TelegramBroadcast $broadcast) use ($broadcaster, &$broadcasts) {
            $broadcasts += $broadcaster->send($broadcast);
        });

        $scheduled = $queue->releaseDue();

        $this->info("Blog posts: {$posts}; messages: {$broadcasts}; scheduled posts sent: {$scheduled}.");

        return self::SUCCESS;
    }
}
