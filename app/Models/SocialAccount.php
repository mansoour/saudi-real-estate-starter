<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A Google or Apple sign-in linked to a member's account: the provider's own id for them,
 * and the email it gave (Apple's may be a private relay address).
 */
#[Fillable(['user_id', 'provider', 'provider_user_id', 'email'])]
class SocialAccount extends Model
{
    public const PROVIDERS = ['google', 'apple'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
