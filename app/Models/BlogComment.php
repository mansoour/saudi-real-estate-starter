<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A comment on a blog post, by a member or a visitor. Shown once approved; held for
 * review according to Settings → Blog.
 */
#[Fillable(['post_id', 'user_id', 'author_name', 'author_email', 'body', 'status', 'ip_hash'])]
class BlogComment extends Model
{
    public const STATUSES = ['pending', 'approved', 'hidden'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  Builder<BlogComment>  $query
     */
    public function scopeApproved(Builder $query): void
    {
        $query->where('status', 'approved');
    }

    public function authorName(): string
    {
        return $this->user?->name ?? (string) $this->author_name;
    }
}
