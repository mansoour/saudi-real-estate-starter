<?php

namespace App\Jobs;

use App\Models\BlogIdea;
use App\Services\Blog\IdeaArticleWriter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Writes the drafts for one article idea (App\Services\Blog\IdeaArticleWriter): the article in
 * the main language, then (as its own job, so each stays within the queue's time) its translation. Not
 * retried by itself: a failure shows on the idea for staff to write again.
 */
class WriteBlogIdea implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /** One article: up to two long Gemini answers (a second when the first misses the search checklist). Below the queue's retry_after (420). */
    public int $timeout = 360;

    public function __construct(public readonly int $ideaId, public readonly string $step = 'original') {}

    public function uniqueId(): string
    {
        return $this->ideaId.'-'.$this->step;
    }

    public function handle(IdeaArticleWriter $writer): void
    {
        $idea = BlogIdea::query()->find($this->ideaId);
        if ($idea === null || $idea->status !== 'writing') {
            return;
        }
        if ($this->step === 'translation') {
            $writer->writeTranslation($idea);
        } elseif ($writer->writeOriginal($idea)) {
            self::dispatch($idea->id, 'translation');
        }
    }

    public function failed(?Throwable $exception): void
    {
        $idea = BlogIdea::query()->whereKey($this->ideaId)->where('status', 'writing')->first();
        $idea?->update(['status' => $idea->post_id ? 'drafted' : 'failed', 'error' => mb_substr((string) $exception?->getMessage(), 0, 500)]);
    }
}
