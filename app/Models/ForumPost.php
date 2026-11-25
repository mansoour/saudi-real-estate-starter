<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * A post in a thread, written in Markdown (shown through PostRenderer, never as raw HTML).
 */
#[Fillable(['thread_id', 'user_id', 'body', 'is_first', 'edited_at', 'edited_by'])]
class ForumPost extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['is_first' => 'boolean', 'helpful_count' => 'integer', 'edited_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<ForumThread, $this>
     */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(ForumThread::class, 'thread_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }

    /**
     * @return HasMany<ForumAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(ForumAttachment::class, 'post_id');
    }

    /**
     * Members who found the post helpful.
     *
     * @return BelongsToMany<User, $this>
     */
    public function voters(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'forum_post_votes', 'post_id', 'user_id');
    }

    /** A plain-text excerpt for notifications and page descriptions. */
    public function excerpt(int $length = 160): string
    {
        $text = preg_replace('/[#>*_`~\[\]()!|-]+/', ' ', $this->body) ?? '';

        return Str::limit(trim((string) preg_replace('/\s+/', ' ', $text)), $length);
    }
}
