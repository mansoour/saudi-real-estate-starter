<?php

namespace App\Models;

use App\Support\HasLocalizedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Something the application checks by a stable code (App\Billing\Entitlements::allows()):
 * switched on or off for everyone, with one allowance per member (null: unlimited).
 */
#[Fillable(['code', 'name', 'description', 'is_enabled', 'allowance', 'sort_order'])]
class Feature extends Model
{
    use HasLocalizedFields;

    public const LOCALIZED = ['name', 'description'];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'allowance' => 'integer'];
    }
}
