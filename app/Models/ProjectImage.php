<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One picture of a project; the first is its cover. */
#[Fillable(['project_id', 'path', 'sort_order'])]
class ProjectImage extends Model
{
    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** The picture's address, optionally as a lighter copy at most $width pixels wide (480 or 800). */
    public function url(?int $width = null): string
    {
        return route('media.project-image', ['image' => $this->id, 'file' => basename($this->path), ...($width ? ['w' => $width] : [])]);
    }
}
