<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One picture of a property; the first is its cover. */
#[Fillable(['property_id', 'path', 'sort_order'])]
class PropertyImage extends Model
{
    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** The picture's address, optionally as a lighter copy at most $width pixels wide (480 or 800). */
    public function url(?int $width = null): string
    {
        return route('media.property-image', ['image' => $this->id, 'file' => basename($this->path), ...($width ? ['w' => $width] : [])]);
    }
}
