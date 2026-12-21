<?php

namespace App\Models;

use App\Support\HasLocalizedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A district (neighbourhood) of a city. Properties store its code with the city's. */
#[Fillable(['city_id', 'code', 'name', 'is_active', 'sort_order'])]
class District extends Model
{
    use HasLocalizedFields;

    public const LOCALIZED = ['name'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<City, $this> */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function usage(): int
    {
        $city = $this->city?->code;

        return Property::query()->where('city', $city)->where('district', $this->code)->count()
            + PropertyRequest::query()->where('details->city', $city)->where('details->district', $this->code)->count();
    }
}
