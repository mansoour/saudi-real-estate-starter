<?php

namespace App\Models;

use App\Notifications\StaffAlerts;
use Database\Factories\KnowledgeQuestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A question people ask the assistants, with the similar ones grouped under it (ADR-016): how
 * often and when, how it was last answered, and its status. Staff verify an answer (it is
 * then given again, with no AI call, to anyone asking something close enough), correct a
 * wrong one, or put an unanswered one right.
 */
#[Fillable(['question', 'locale', 'embedding', 'status', 'kind', 'last_answer', 'answer_ar', 'answer_en', 'asked_count', 'down_votes', 'last_asked_at', 'verified_by', 'verified_at'])]
#[Hidden(['embedding'])]
class KnowledgeQuestion extends Model
{
    /** @use HasFactory<KnowledgeQuestionFactory> */
    use HasFactory;

    /** Answered by AI, not checked by staff. */
    public const AI = 'ai';

    /** Nothing in the knowledge base answered it. */
    public const UNANSWERED = 'unanswered';

    /** Rated 👎 or flagged by staff. */
    public const WRONG = 'wrong';

    /** Staff checked the answer; it is reused. */
    public const VERIFIED = 'verified';

    /** Not about the site: nothing to do. */
    public const OFF_TOPIC = 'off_topic';

    public const STATUSES = [self::UNANSWERED, self::WRONG, self::AI, self::VERIFIED, self::OFF_TOPIC];

    /** Waiting for staff. */
    public const NEEDS_REVIEW = [self::UNANSWERED, self::WRONG];

    protected static function booted(): void
    {
        // Staff hear when a question starts waiting for review (not again while it waits).
        static::saved(function (KnowledgeQuestion $question): void {
            if (in_array($question->status, self::NEEDS_REVIEW, true) && ($question->wasRecentlyCreated || $question->wasChanged('status'))) {
                StaffAlerts::send('staff_knowledge_review', [
                    'question' => Str::limit($question->question, 90),
                    'question_status' => $question->status,
                ], route('admin.knowledge.questions.show', $question), auth()->user());
            }
        });
    }

    protected function casts(): array
    {
        return [
            'last_asked_at' => 'datetime', 'verified_at' => 'datetime', 'asked_count' => 'integer', 'down_votes' => 'integer', 'up_votes' => 'integer',
            'forum_with_answer' => 'boolean', 'forum_decided_at' => 'datetime',
        ];
    }

    /** The forum section it goes in (App\Services\Community\ChatQuestions). @return BelongsTo<ForumCategory, $this> */
    public function forumCategory(): BelongsTo
    {
        return $this->belongsTo(ForumCategory::class, 'forum_category_id');
    }

    /** The thread it became. @return BelongsTo<ForumThread, $this> */
    public function forumThread(): BelongsTo
    {
        return $this->belongsTo(ForumThread::class, 'forum_thread_id');
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * @param  Builder<KnowledgeQuestion>  $query
     */
    public function scopeNeedsReview(Builder $query): void
    {
        $query->whereIn('status', self::NEEDS_REVIEW);
    }

    /** The verified answer in $locale, else in the other language. */
    public function verifiedAnswer(string $locale): ?string
    {
        return ($locale === 'en' ? $this->answer_en : $this->answer_ar) ?: ($this->answer_ar ?: $this->answer_en);
    }
}
