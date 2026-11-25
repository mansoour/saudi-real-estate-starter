<?php

namespace App\Models;

use App\Localization\LocaleRegistry;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name', 'native_name', 'direction', 'plural_forms', 'is_active', 'sort_order'])]
class Locale extends Model
{
    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    protected static function booted(): void
    {
        static::saved(fn () => app(LocaleRegistry::class)->flush());
        static::deleted(fn () => app(LocaleRegistry::class)->flush());
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'plural_forms' => 'integer',
            'sort_order' => 'integer',
        ];
    }
}
