<?php

namespace App\Models;

use App\Support\TitleCase;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A forum thread: its opening post is the first ForumPost; counters and the last-post
 * details are kept on the row for fast lists.
 */
#[Fillable(['category_id', 'user_id', 'title', 'prefix', 'slug', 'is_pinned', 'is_locked', 'accepted_post_id', 'last_post_at', 'last_post_user_id'])]
class ForumThread extends Model
{
    use SoftDeletes;

    /** English titles are saved in title case; titles with Arabic are left as written. */
    protected static function booted(): void
    {
        static::saving(function (ForumThread $thread): void {
            if ($thread->isDirty('title') && is_string($thread->title) && preg_match('/\p{Arabic}/u', $thread->title) !== 1) {
                $thread->title = TitleCase::english($thread->title);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_pinned' => 'boolean',
            'is_locked' => 'boolean',
            'views_count' => 'integer',
            'replies_count' => 'integer',
            'last_post_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ForumCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ForumCategory::class, 'category_id');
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
    public function lastPoster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_post_user_id');
    }

    /**
     * @return HasMany<ForumPost, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(ForumPost::class, 'thread_id');
    }

    /**
     * @return HasOne<ForumPost, $this>
     */
    public function firstPost(): HasOne
    {
        return $this->hasOne(ForumPost::class, 'thread_id')->where('is_first', true);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'forum_thread_followers', 'thread_id', 'user_id');
    }

    public function url(): string
    {
        return route('community.threads.show', ['thread' => $this->id, 'slug' => $this->slug]);
    }

    public function isAnswered(): bool
    {
        return $this->accepted_post_id !== null;
    }
}
