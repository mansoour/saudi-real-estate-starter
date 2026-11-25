<?php

namespace App\Models;

use App\Support\HasLocalizedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Something a plan can include, by a stable code the application checks
 * (App\Billing\Entitlements::allows()), with an optional allowance per plan.
 */
#[Fillable(['code', 'name', 'description', 'is_enabled', 'sort_order', 'extra_use_price'])]
class Feature extends Model
{
    use HasLocalizedFields;

    public const LOCALIZED = ['name', 'description'];

    protected function casts(): array
    {
        // extra_use_price: one extra use of a limited feature, for pack prices (Admin → Billing → Extra uses).
        return ['is_enabled' => 'boolean', 'extra_use_price' => 'decimal:2'];
    }

    public function plans(): BelongsToMany
    {
        return $this->belongsToMany(Plan::class)->withPivot('allowance');
    }
}
