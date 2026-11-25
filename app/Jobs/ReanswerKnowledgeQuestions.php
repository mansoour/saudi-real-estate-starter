<?php

namespace App\Jobs;

use App\Models\KnowledgeQuestion;
use App\Services\Knowledge\KnowledgeAnswerer;
use App\Services\Knowledge\KnowledgeIndex;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Unanswered questions asked again, when staff ask for it (Admin → Knowledge → Questions): the
 * knowledge base is brought up to date first, then each question (the most recently asked
 * first) gets what the assistant would answer now. One answered now becomes an AI answer, one
 * now seen as off-topic is filed so; the rest stay unanswered. One run at a time (ADR-016).
 */
class ReanswerKnowledgeQuestions implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Questions asked again per run, to keep the AI calls bounded. */
    public const LIMIT = 200;

    public int $timeout = 1800;

    public int $tries = 1;

    public function handle(KnowledgeIndex $index, KnowledgeAnswerer $answerer): void
    {
        $index->syncAll();

        $questions = KnowledgeQuestion::query()->where('status', KnowledgeQuestion::UNANSWERED)->latest('last_asked_at')->limit(self::LIMIT)->get();
        foreach ($questions as $question) {
            // As a test: no hourly cap, nothing counted or filed twice; personal questions need the member, so stay.
            $answer = $answerer->ask($question->question, $question->locale === 'en' ? 'en' : 'ar', null, 'reanswer', test: true);
            $status = match ($answer->kind) {
                'general', 'verified' => KnowledgeQuestion::AI,
                'off_topic' => KnowledgeQuestion::OFF_TOPIC,
                default => null,
            };

            if ($status !== null) {
                $question->update(['status' => $status, 'kind' => $answer->kind, 'last_answer' => $answer->text]);
            }
        }
    }
}
