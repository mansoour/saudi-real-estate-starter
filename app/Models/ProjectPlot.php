<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A plot or unit in a project: its number, area, price (optional) and whether it is available,
 * reserved or sold, with its shape on the plan picture as points in percent of the picture.
 */
#[Fillable(['project_id', 'number', 'area', 'price', 'status', 'shape', 'sort_order'])]
class ProjectPlot extends Model
{
    public const STATUSES = ['available', 'reserved', 'sold'];

    protected function casts(): array
    {
        return ['area' => 'decimal:2', 'price' => 'decimal:2', 'shape' => 'array'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
