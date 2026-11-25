<?php

namespace App\Services\Knowledge;

use App\Models\KnowledgeChunk;
use App\Models\KnowledgeQuestion;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Community\ChatQuestions;
use Illuminate\Database\Eloquent\Builder;

/**
 * The library of questions people ask (ADR-016): each question joins the closest one already
 * there (same meaning, any wording or language) or starts a new one; how it was answered
 * decides its status. Staff verify, correct or dismiss; a verified answer is given again to
 * questions close enough, with no AI call, and is part of the knowledge base.
 */
class KnowledgeLibrary
{
    /** How alike two questions must be to be the same question. */
    private const SAME_QUESTION = 0.9;

    public function __construct(private readonly KnowledgeIndex $index, private readonly AuditLogger $audit) {}

    /**
     * The verified question closest to this one, when close enough to reuse its answer.
     *
     * @param  list<float>  $vector
     * @return array{question: KnowledgeQuestion, score: float}|null
     */
    public function verifiedMatch(array $vector, float $minimum): ?array
    {
        return $this->closest(KnowledgeQuestion::query()->where('status', KnowledgeQuestion::VERIFIED), $vector, $minimum);
    }

    /**
     * The question in the library closest to this one, when at least $minimum alike (any status).
     *
     * @param  list<float>  $vector
     * @return array{question: KnowledgeQuestion, score: float}|null
     */
    public function closestTo(array $vector, float $minimum): ?array
    {
        return $this->closest(KnowledgeQuestion::query(), $vector, $minimum);
    }

    /**
     * Files a question with how it was answered.
     *
     * @param  list<float>|null  $vector
     */
    public function record(string $text, string $locale, ?array $vector, KnowledgeAnswer $answer): ?KnowledgeQuestion
    {
        // Answers that are not about knowledge (limits, links, switched off) are not questions to review.
        if (! in_array($answer->kind, ['verified', 'general', 'personal', 'unanswered', 'off_topic'], true)) {
            return null;
        }

        $status = match ($answer->kind) {
            'unanswered' => KnowledgeQuestion::UNANSWERED,
            'off_topic' => KnowledgeQuestion::OFF_TOPIC,
            default => KnowledgeQuestion::AI,
        };

        $match = $vector ? $this->closest(KnowledgeQuestion::query(), $vector, self::SAME_QUESTION) : null;
        if ($match) {
            $question = $match['question'];
            $question->fill([
                'asked_count' => $question->asked_count + 1,
                'last_asked_at' => now(),
                'kind' => $answer->kind === 'verified' ? $question->kind : $answer->kind,
                'last_answer' => $answer->kind === 'verified' ? $question->last_answer : $answer->text,
                // A verified or dismissed question keeps its status; a new unanswered ask reopens an AI one.
                'status' => in_array($question->status, [KnowledgeQuestion::VERIFIED, KnowledgeQuestion::OFF_TOPIC, KnowledgeQuestion::WRONG], true) ? $question->status : $status,
            ])->save();

            return $question;
        }

        return KnowledgeQuestion::query()->create([
            'question' => mb_substr($text, 0, 2000),
            'locale' => $locale,
            'embedding' => $vector ? KnowledgeChunk::pack($vector) : null,
            'status' => $status,
            'kind' => $answer->kind,
            'last_answer' => $answer->text,
            'last_asked_at' => now(),
        ]);
    }

    /** A 👍 from the person asked: the answer helped (it can then go to the forums with the question). */
    public function rateUp(KnowledgeQuestion $question): void
    {
        $question->increment('up_votes');
    }

    /** A 👎 from the person asked: the question waits for staff. */
    public function rateDown(KnowledgeQuestion $question): void
    {
        $question->increment('down_votes');
        if ($question->status === KnowledgeQuestion::AI) {
            $question->update(['status' => KnowledgeQuestion::WRONG]);
        }
    }

    /** Staff's answer, checked: reused from now on and part of the knowledge base. */
    public function verify(KnowledgeQuestion $question, ?string $answerAr, ?string $answerEn, User $staff): void
    {
        $question->update(['answer_ar' => $answerAr, 'answer_en' => $answerEn, 'status' => KnowledgeQuestion::VERIFIED, 'verified_by' => $staff->id, 'verified_at' => now()]);
        $this->index->sync('answer', (string) $question->id);
        $this->audit->record('knowledge.question_verified', $question, actor: $staff);
        // Already in the forums without an answer: this one becomes its reply.
        app(ChatQuestions::class)->answerLater($question->fresh());
    }

    public function setStatus(KnowledgeQuestion $question, string $status, User $staff): void
    {
        $question->update(['status' => $status]);
        // No longer verified: no longer reused nor in the knowledge base.
        $this->index->sync('answer', (string) $question->id);
        $this->audit->record('knowledge.question_'.$status, $question, actor: $staff);
    }

    /**
     * @param  Builder<KnowledgeQuestion>  $query
     * @param  list<float>  $vector
     * @return array{question: KnowledgeQuestion, score: float}|null
     */
    private function closest($query, array $vector, float $minimum): ?array
    {
        $best = null;
        foreach ($query->whereNotNull('embedding')->lazyById(500) as $question) {
            $other = KnowledgeChunk::unpack((string) $question->embedding);
            $score = 0.0;
            foreach ($vector as $i => $value) {
                $score += $value * ($other[$i] ?? 0.0);
            }
            if ($score >= $minimum && ($best === null || $score > $best['score'])) {
                $best = ['question' => $question, 'score' => round($score, 4)];
            }
        }

        return $best;
    }
}
