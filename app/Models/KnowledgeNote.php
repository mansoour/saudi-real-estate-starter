<?php

namespace App\Models;

use Database\Factories\KnowledgeNoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something staff want the assistants to know that no page says (ADR-016), in Arabic and
 * optionally English, until an optional date. Indexed like any other source.
 */
#[Fillable(['title_ar', 'title_en', 'body_ar', 'body_en', 'valid_until', 'is_active', 'updated_by'])]
class KnowledgeNote extends Model
{
    /** @use HasFactory<KnowledgeNoteFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['valid_until' => 'date', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * On and not past its date (Riyadh).
     *
     * @param  Builder<KnowledgeNote>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->where('is_active', true)->where(fn (Builder $q) => $q->whereNull('valid_until')
            ->orWhereDate('valid_until', '>=', now(config('saas.business_timezone'))->toDateString()));
    }
}
