<?php

namespace App\Services\Knowledge;

use App\Jobs\IndexKnowledgeSource;
use App\Models\Faq;
use App\Models\KnowledgeNote;
use App\Models\Post;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Support\Facades\Event;

/**
 * Keeps the knowledge base up to date (ADR-016): saving or removing a source queues its
 * re-indexing. Not while migrations run (they load data in bulk): `saas:knowledge-sync`
 * after a deploy, and every night, covers that.
 */
final class KnowledgeHooks
{
    private static bool $paused = false;

    public static function register(): void
    {
        Event::listen(MigrationsStarted::class, fn () => self::$paused = true);
        Event::listen(MigrationsEnded::class, fn () => self::$paused = false);

        self::watch(Faq::class, fn (Faq $faq) => [['faq', $faq->id]]);
        self::watch(Post::class, fn (Post $post) => [['post', $post->id]]);
        self::watch(KnowledgeNote::class, fn (KnowledgeNote $note) => [['note', $note->id]]);
    }

    /**
     * @param  class-string<Model>  $model
     * @param  callable(Model): list<array{0: string, 1: int|string|null}>  $sources
     */
    private static function watch(string $model, callable $sources): void
    {
        $queue = function (Model $record) use ($sources): void {
            if (self::$paused) {
                return;
            }
            foreach ($sources($record) as [$type, $key]) {
                if ($key !== null) {
                    IndexKnowledgeSource::dispatch($type, (string) $key)->afterCommit();
                }
            }
        };

        $model::saved($queue);
        $model::deleted($queue);
    }
}
