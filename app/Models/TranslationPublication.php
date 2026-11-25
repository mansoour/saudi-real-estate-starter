<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Immutable: a publication is never edited; restoring creates a new version.
 */
#[Fillable(['locale', 'version', 'lines', 'change_count', 'restored_from_version', 'published_by'])]
class TranslationPublication extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'lines' => 'array',
            'version' => 'integer',
            'change_count' => 'integer',
            'restored_from_version' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
