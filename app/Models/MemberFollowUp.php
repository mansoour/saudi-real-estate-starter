<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A follow-up email that went to a member (App\Notifications\FollowUps): its kind, what it was
 * about (a trial, a subscription, a stretch away), how many times and when last, so each one
 * goes once per occasion.
 */
#[Fillable(['user_id', 'kind', 'subject', 'sent_count', 'last_sent_at'])]
class MemberFollowUp extends Model
{
    protected $attributes = ['sent_count' => 0];

    protected function casts(): array
    {
        return ['sent_count' => 'integer', 'last_sent_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
