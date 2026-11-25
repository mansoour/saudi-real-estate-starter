<?php

namespace App\Jobs;

use App\Models\SocialPost;
use App\Services\Studio\Publisher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Sends one scheduled Studio post (App\Services\Studio\Publisher), once: a post staff took
 * back from the queue meanwhile is left alone. It is not retried by itself, so nothing is
 * posted twice; a failure shows on the post for staff to schedule again.
 */
class PublishSocialPost implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public readonly int $postId) {}

    public function uniqueId(): string
    {
        return (string) $this->postId;
    }

    public function handle(Publisher $publisher): void
    {
        $post = SocialPost::query()->find($this->postId);
        if ($post && $post->status === 'scheduled' && $post->scheduled_at?->lte(now())) {
            $publisher->publish($post);
        }
    }
}
