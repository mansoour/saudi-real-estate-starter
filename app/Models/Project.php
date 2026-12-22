<?php

namespace App\Models;

use App\Support\HasLocalizedFields;
use App\Support\RealEstateCatalog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * A project the office markets: a land plan (مخطط أراضٍ) or a development of homes or shops, with
 * its plots or units (App\Models\ProjectPlot) available, reserved or sold, a plan picture they can
 * be drawn on, a PDF brochure, pictures and its place on the map. Edited in Admin → Projects.
 */
#[Fillable([
    'slug', 'kind', 'title', 'description', 'features', 'city', 'district', 'latitude', 'longitude',
    'plan_path', 'brochure_path', 'brochure_size', 'status', 'published_at', 'sort_order', 'created_by',
])]
class Project extends Model
{
    use HasLocalizedFields;

    public const LOCALIZED = ['title', 'description', 'features'];

    public const KINDS = ['land', 'residential', 'commercial'];

    public const STATUSES = ['draft', 'published'];

    public const DISK = 'media';

    protected function casts(): array
    {
        return ['latitude' => 'decimal:7', 'longitude' => 'decimal:7', 'published_at' => 'datetime', 'brochure_size' => 'integer'];
    }

    /** @return HasMany<ProjectPlot, $this> */
    public function plots(): HasMany
    {
        return $this->hasMany(ProjectPlot::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<ProjectImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(ProjectImage::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @param Builder<Project> $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published')->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function isPublic(): bool
    {
        return $this->status === 'published' && $this->published_at !== null && $this->published_at->lte(now());
    }

    public function url(): string
    {
        return route('projects.show', $this);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** A new address from the title (Latin letters only, else "project-…"). */
    public static function slugFor(string $title): string
    {
        $base = Str::slug($title) ?: 'project-'.Str::lower(Str::random(6));
        $slug = $base;
        for ($i = 2; static::query()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    public function locationLabel(): string
    {
        $catalog = app(RealEstateCatalog::class);

        return collect([$this->district && $this->city ? $catalog->districtName($this->city, $this->district) : null, $this->city ? $catalog->cityName($this->city) : null])
            ->filter()->implode(__('properties.location_separator'));
    }

    /** How many plots are available, reserved and sold. @return array{available: int, reserved: int, sold: int} */
    public function counts(): array
    {
        $plots = $this->relationLoaded('plots') ? $this->plots : $this->plots()->get(['status']);

        return array_merge(['available' => 0, 'reserved' => 0, 'sold' => 0], $plots->countBy('status')->only(ProjectPlot::STATUSES)->all());
    }

    /** The smallest area still available, in square metres. */
    public function smallestAvailableArea(): ?float
    {
        $areas = ($this->relationLoaded('plots') ? $this->plots : $this->plots()->get())->where('status', 'available')->pluck('area')->filter();

        return $areas->isEmpty() ? null : (float) $areas->min();
    }

    /** The features as a list, one a line, in the current language. @return list<string> */
    public function featureList(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $this->localized('features')))));
    }

    public function hasLocation(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    public function mapLink(): ?string
    {
        return $this->hasLocation() ? 'https://www.google.com/maps/search/?api=1&query='.((float) $this->latitude).','.((float) $this->longitude) : null;
    }

    public function planUrl(): ?string
    {
        return $this->plan_path ? route('media.project-file', ['project' => $this, 'file' => 'plan', 'name' => basename($this->plan_path)]) : null;
    }

    public function brochureUrl(): ?string
    {
        return $this->brochure_path ? route('media.project-file', ['project' => $this, 'file' => 'brochure', 'name' => basename($this->brochure_path)]) : null;
    }

    /** Whether every plot has a shape drawn on the plan picture. */
    public function plotsAreDrawn(): bool
    {
        $plots = $this->relationLoaded('plots') ? $this->plots : $this->plots()->get();

        return $this->plan_path !== null && $plots->isNotEmpty() && $plots->every(fn (ProjectPlot $plot) => is_array($plot->shape) && count($plot->shape) >= 3);
    }

    /**
     * Plots laid out as a plan when none are drawn: blocks of two rows (up to ten plots each) with
     * streets between them, in a 1000-wide drawing.
     *
     * @return array{width: int, height: int, plots: list<array{plot: ProjectPlot, x: float, y: float, w: float, h: float}>, streets: list<array{x: float, y: float, w: float, h: float}>}
     */
    public function autoPlan(): array
    {
        /** @var Collection<int, ProjectPlot> $plots */
        $plots = $this->relationLoaded('plots') ? $this->plots : $this->plots()->get();
        $perRow = 5;
        $blocks = $plots->values()->chunk($perRow * 2);
        $blocksPerLine = $blocks->count() > 1 ? 2 : 1;
        $street = 46;
        $gap = 4;
        $blockWidth = (1000 - $street * ($blocksPerLine + 1)) / $blocksPerLine;
        $plotWidth = ($blockWidth - $gap * ($perRow - 1)) / $perRow;
        $plotHeight = 110;
        $blockHeight = $plotHeight * 2 + $gap;
        $lines = (int) ceil(max(1, $blocks->count()) / $blocksPerLine);
        $height = $street * ($lines + 1) + $blockHeight * $lines;

        $laid = [];
        foreach ($blocks->values() as $index => $block) {
            $left = $street + ($index % $blocksPerLine) * ($blockWidth + $street);
            $top = $street + intdiv($index, $blocksPerLine) * ($blockHeight + $street);
            foreach ($block->values() as $position => $plot) {
                $laid[] = ['plot' => $plot, 'x' => $left + ($position % $perRow) * ($plotWidth + $gap), 'y' => $top + intdiv($position, $perRow) * ($plotHeight + $gap), 'w' => $plotWidth, 'h' => $plotHeight];
            }
        }

        $streets = [];
        for ($i = 0; $i <= $lines; $i++) {
            $streets[] = ['x' => 0, 'y' => $i * ($blockHeight + $street), 'w' => 1000, 'h' => $street];
        }
        for ($i = 0; $i <= $blocksPerLine; $i++) {
            $streets[] = ['x' => $i * ($blockWidth + $street), 'y' => 0, 'w' => $street, 'h' => $height];
        }

        return ['width' => 1000, 'height' => (int) ceil($height), 'plots' => $laid, 'streets' => $streets];
    }
}
