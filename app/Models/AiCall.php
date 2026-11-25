<?php

namespace App\Models;

use App\Services\Community\ChatQuestions;
use Database\Factories\AiCallFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One call to the AI, with its feature, member, model, tokens and cost (USD); see the
 * create_ai_calls_table migration. Kept for a year (`model:prune`).
 */
#[Fillable(['feature', 'user_id', 'subject_type', 'subject_id', 'operation', 'model', 'model_version', 'status', 'error', 'input_tokens', 'output_tokens', 'thinking_tokens', 'tokens_estimated', 'searches', 'cost_usd', 'duration_ms', 'created_at'])]
class AiCall extends Model
{
    /** @use HasFactory<AiCallFactory> */
    use HasFactory, MassPrunable;

    public const UPDATED_AT = null;

    public const OK = 'ok';

    public const FAILED = 'failed';

    /** What each call was for: member features first (their plan codes), then staff and system work. */
    public const FEATURES = [
        'chat_assistant', 'ai_basic', 'ai_writing', 'ai_review',
        'blog_article', 'studio_post', 'knowledge_index', 'knowledge_test', 'knowledge_learn', 'forum_questions',
        'connection_test', 'other',
    ];

    public const OPERATIONS = ['text', 'json', 'search', 'embed'];

    protected function casts(): array
    {
        return [
            'tokens_estimated' => 'boolean',
            'cost_usd' => 'decimal:6',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Where staff see what the task produced: the Telegram question it filed; for work with no
     * single subject, the page that lists it. None for a member's own use (their name links to them) or a test.
     */
    public function resultUrl(): ?string
    {
        $id = $this->subject_id;

        return match (true) {
            $this->subject_type === (new KnowledgeQuestion)->getMorphClass() && $id !== null => KnowledgeQuestion::query()->find($id)?->forumThread?->url()
                ?? route('admin.knowledge.forum', KnowledgeQuestion::query()->whereKey($id)->value('forum_status') === ChatQuestions::REVIEW ? [] : ['show' => 'skipped']),
            $this->feature === 'blog_article' => route('admin.blog.index'),
            $this->feature === 'studio_post' => route('admin.studio.index'),
            $this->subject_type === (new ChatContact)->getMorphClass() && $id !== null => route('admin.chats.show', $id),
            in_array($this->feature, ['knowledge_index', 'knowledge_test'], true) => route('admin.knowledge.questions'),
            default => null,
        };
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subYear());
    }
}
