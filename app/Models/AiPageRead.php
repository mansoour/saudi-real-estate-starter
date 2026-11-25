<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * How many times an AI assistant read a page on one day (Riyadh), and why: for a person's
 * question, to index it for its search, or to train its models (App\Services\Analytics\AiReads).
 */
#[Fillable(['day', 'assistant', 'kind', 'path', 'hits'])]
class AiPageRead extends Model
{
    use MassPrunable;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['hits' => 'integer'];
    }

    /** Kept as long as visit statistics: 12 months. */
    public function prunable(): Builder
    {
        return static::query()->where('day', '<', now(config('saas.business_timezone'))->subMonths(12)->toDateString());
    }
}
