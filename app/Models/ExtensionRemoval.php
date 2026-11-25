<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An answer to "why did you remove the extension?" (the page Chrome opens when it is removed):
 * the keys of the reasons chosen (ExtensionRemovalReason), an optional note and the version.
 */
#[Fillable(['user_id', 'reasons', 'comment', 'version', 'locale'])]
class ExtensionRemoval extends Model
{
    protected function casts(): array
    {
        return ['reasons' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
