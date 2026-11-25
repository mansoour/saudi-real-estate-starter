<?php

namespace App\Models;

use Database\Factories\BlogIdeaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A topic for a blog article in Admin → Blog → Article ideas, from finding it to its article
 * being published: AI writes a draft in each language, staff review them and set when they
 * go live.
 */
#[Fillable(['kind', 'source_type', 'source_id', 'topic', 'label', 'notes', 'status', 'post_id', 'scheduled_at', 'error', 'created_by'])]
class BlogIdea extends Model
{
    /** @use HasFactory<BlogIdeaFactory> */
    use HasFactory;

    /** Where an idea stands: found, being written, written (drafts to review), given a publish time, set aside, or failed to write. */
    public const STATUSES = ['idea', 'writing', 'drafted', 'scheduled', 'dismissed', 'failed'];

    /** What an article is about. */
    public const KINDS = ['question', 'forum', 'custom'];

    /** The blog section each kind of article goes in (by the section's slug). */
    public const CATEGORIES = ['question' => 'guides', 'forum' => 'guides', 'custom' => 'articles'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime'];
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /** The article written for it, in the main language; the other language is its translation. */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Scheduled and its time has come. */
    public function isPublished(): bool
    {
        return $this->status === 'scheduled' && $this->post?->isPublished() === true;
    }
}
