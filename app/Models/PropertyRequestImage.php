<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A picture an owner sent with a property to list (staff only). */
#[Fillable(['property_request_id', 'path', 'sort_order'])]
class PropertyRequestImage extends Model
{
    /** @return BelongsTo<PropertyRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(PropertyRequest::class, 'property_request_id');
    }

    public function url(?int $width = null): string
    {
        return route('admin.requests.image', ['image' => $this->id, ...($width ? ['w' => $width] : [])]);
    }
}
