<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A picture attached to a forum post, stored on the member-uploads disk.
 */
#[Fillable(['post_id', 'path', 'mime', 'size', 'width', 'height'])]
class ForumAttachment extends Model
{
    /** Pictures per post, and the largest file in kilobytes. */
    public const MAX_PER_POST = 4;

    public const MAX_KB = 4096;

    /**
     * @return BelongsTo<ForumPost, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(ForumPost::class, 'post_id');
    }

    public function url(): string
    {
        return route('community.attachments.show', $this);
    }
}
