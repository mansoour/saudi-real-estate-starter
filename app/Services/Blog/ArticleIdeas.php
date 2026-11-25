<?php

namespace App\Services\Blog;

use App\Models\BlogIdea;
use App\Models\ForumThread;
use App\Models\KnowledgeQuestion;
use App\Support\SitePages;
use Illuminate\Database\Eloquent\Model;

/**
 * Finds topics for blog articles in the site's own activity, as ideas in Admin → Blog →
 * Article ideas: the questions people ask the assistants most, and the community threads
 * with the most replies. Staff add topics of their own too. Each topic is suggested once;
 * staff decide which become articles.
 */
class ArticleIdeas
{
    /** A question asked at least this often becomes a guide. */
    private const QUESTION_ASKED = 3;

    /** A thread with at least this many replies becomes a guide. */
    private const THREAD_REPLIES = 5;

    /** How many busy threads are looked at per run. */
    private const THREADS = 20;

    /** @return int how many new ideas were added */
    public function find(): int
    {
        $added = 0;
        // No new ideas while the blog is off (switched off, or hidden under Pages).
        if (app(SitePages::class)->isHidden('blog')) {
            return 0;
        }

        // Questions people really ask (not the help answers staff wrote ahead), with an answer to build on.
        KnowledgeQuestion::query()->whereIn('status', [KnowledgeQuestion::VERIFIED, KnowledgeQuestion::AI])->where('asked_count', '>=', self::QUESTION_ASKED)
            ->get()->each(function (KnowledgeQuestion $question) use (&$added) {
                $added += $this->add('question', $question, mb_substr($question->question, 0, 250));
            });

        // Busy forum threads, while the community is on.
        ForumThread::query()->when(! app(SitePages::class)->communityOn(), fn ($query) => $query->whereRaw('1 = 0'))
            ->withCount('posts')->having('posts_count', '>', self::THREAD_REPLIES)
            ->orderByDesc('posts_count')->take(self::THREADS)->get()
            ->each(function (ForumThread $thread) use (&$added) {
                $added += $this->add('forum', $thread, mb_substr((string) $thread->title, 0, 250));
            });

        return $added;
    }

    private function add(string $kind, ?Model $source, string $label, ?string $topic = null): int
    {
        $idea = BlogIdea::query()->firstOrCreate(
            ['kind' => $kind, 'topic' => $topic ?? (string) $source?->getKey()],
            ['source_type' => $source?->getMorphClass(), 'source_id' => $source?->getKey(), 'label' => mb_substr($label, 0, 250), 'status' => 'idea'],
        );

        return $idea->wasRecentlyCreated ? 1 : 0;
    }
}
