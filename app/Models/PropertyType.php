<?php

namespace App\Models;

use App\Support\HasLocalizedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** A kind of property (villa, apartment, land, ...), managed in Admin > Properties > Types. Properties store its code. */
#[Fillable(['code', 'name', 'has_rooms', 'is_active', 'sort_order'])]
class PropertyType extends Model
{
    use HasLocalizedFields;

    public const LOCALIZED = ['name'];

    protected function casts(): array
    {
        return ['has_rooms' => 'boolean', 'is_active' => 'boolean'];
    }

    /** How many properties and requests use it: it cannot be deleted while any do. */
    public function usage(): int
    {
        return Property::query()->where('type', $this->code)->count()
            + PropertyRequest::query()->where('details->type', $this->code)->count();
    }
}
