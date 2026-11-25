<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A comment one member leaves on another's community profile (plain text).
 */
#[Fillable(['profile_id', 'user_id', 'body'])]
class MemberProfileComment extends Model
{
    use SoftDeletes;

    /**
     * @return BelongsTo<MemberProfile, $this>
     */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(MemberProfile::class, 'profile_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
