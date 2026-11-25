<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's report of a forum post or a profile comment for moderators; one per member and item.
 */
#[Fillable(['post_id', 'comment_id', 'user_id', 'reason', 'note', 'resolved_at', 'resolved_by', 'resolution'])]
class ForumReport extends Model
{
    public const REASONS = ['spam', 'abuse', 'off_topic', 'misinformation', 'other'];

    /** dismissed: the post stays; removed: the post was deleted. */
    public const RESOLUTIONS = ['dismissed', 'removed'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<ForumPost, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(ForumPost::class, 'post_id')->withTrashed();
    }

    /**
     * @return BelongsTo<MemberProfileComment, $this>
     */
    public function comment(): BelongsTo
    {
        return $this->belongsTo(MemberProfileComment::class, 'comment_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
