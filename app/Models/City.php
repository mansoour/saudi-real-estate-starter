<?php

namespace App\Models;

use App\Support\HasLocalizedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A city properties are in, with its districts and its page (/cities/{code}), managed in Admin > Properties > Cities. */
#[Fillable(['code', 'name', 'description', 'image_path', 'latitude', 'longitude', 'is_active', 'sort_order'])]
class City extends Model
{
    use HasLocalizedFields;

    public const LOCALIZED = ['name', 'description'];

    public const DISK = 'media';

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'latitude' => 'float', 'longitude' => 'float'];
    }

    /** @return HasMany<District, $this> */
    public function districts(): HasMany
    {
        return $this->hasMany(District::class)->orderBy('sort_order')->orderBy('id');
    }

    public function usage(): int
    {
        return Property::query()->where('city', $this->code)->count()
            + PropertyRequest::query()->where('details->city', $this->code)->count();
    }
}
