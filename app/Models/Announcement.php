<?php

namespace App\Models;

use App\Support\HasLocalizedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A message staff send to members (in-app, and by email when chosen), in every language.
 * Audience: `all`, `staff`, or `plan:{code}`.
 */
#[Fillable(['title', 'body', 'url', 'audience', 'send_email', 'recipients', 'created_by', 'sent_at'])]
class Announcement extends Model
{
    use HasLocalizedFields;

    public const LOCALIZED = ['title', 'body'];

    protected function casts(): array
    {
        return ['send_email' => 'boolean', 'recipients' => 'integer', 'sent_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
