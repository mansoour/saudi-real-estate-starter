<?php

namespace App\Models;

use App\Support\HasLocalizedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A common question and its answer in every language: shown on the help page and,
 * when chosen, on the home page. The chat assistants also answer from them (ADR-016).
 */
#[Fillable(['question', 'answer', 'source_url', 'on_home', 'is_published', 'sort_order', 'updated_by'])]
class Faq extends Model
{
    use HasLocalizedFields;

    public const LOCALIZED = ['question', 'answer'];

    protected function casts(): array
    {
        return ['on_home' => 'boolean', 'is_published' => 'boolean', 'sort_order' => 'integer'];
    }

    /**
     * @param  Builder<Faq>  $query
     */
    public function scopeShown(Builder $query): void
    {
        $query->where('is_published', true)->orderBy('sort_order')->orderBy('id');
    }
}
