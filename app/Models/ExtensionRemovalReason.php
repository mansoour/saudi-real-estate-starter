<?php

namespace App\Models;

use App\Support\HasLocalizedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A reason offered on the extension's removal page (Admin → Chrome extension → Removals). Answers
 * keep the reason's key; a removed reason leaves the page but still names the answers that chose it.
 */
#[Fillable(['key', 'label', 'sort_order'])]
class ExtensionRemovalReason extends Model
{
    use HasLocalizedFields, SoftDeletes;

    public const LOCALIZED = ['label'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    /**
     * @param  Builder<ExtensionRemovalReason>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }
}
