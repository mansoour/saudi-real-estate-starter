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
    'plan_path', 'plan_layout', 'brochure_path', 'brochure_size', 'status', 'published_at', 'sort_order', 'created_by',
])]
class Project extends Model
{
    use HasLocalizedFields;

    public const LOCALIZED = ['title', 'description', 'features'];

    public const KINDS = ['land', 'residential', 'commercial'];

    public const STATUSES = ['draft', 'published'];

    public const DISK = 'media';

    /** What can fill half a block on the plan instead of plots. */
    public const AMENITIES = ['park', 'mosque', 'school', 'commercial', 'parking', 'playground', 'clubhouse', 'pool', 'empty'];

    /** Street widths staff can choose, in metres. */
    public const STREET_WIDTHS = [10, 12, 15, 20, 25, 30, 36, 40, 60];

    protected function casts(): array
    {
        return ['latitude' => 'decimal:7', 'longitude' => 'decimal:7', 'published_at' => 'datetime', 'brochure_size' => 'integer', 'plan_layout' => 'array'];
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

    /** The plan PDF: the one staff uploaded, else one made from the project (App\Services\Projects\ProjectBrochure). */
    public function brochureUrl(): string
    {
        return route('media.project-file', ['project' => $this, 'file' => 'brochure', 'name' => $this->brochure_path ? basename($this->brochure_path) : $this->slug.'.pdf']);
    }

    /** Whether every plot has a shape drawn on the plan picture. */
    public function plotsAreDrawn(): bool
    {
        $plots = $this->relationLoaded('plots') ? $this->plots : $this->plots()->get();

        return $this->plan_path !== null && $plots->isNotEmpty() && $plots->every(fn (ProjectPlot $plot) => is_array($plot->shape) && count($plot->shape) >= 3);
    }

    /**
     * The plan template (Admin → Projects → Plan): blocks in a grid, each two rows of plots, with
     * streets around and between them; any half block can be an amenity instead (a park, a mosque…).
     * Until staff set one, the plots fill blocks of eight, three to a line.
     *
     * @return array{columns: int, rows: int, per_row: int, streets: array{top: int, middle: int, side: int, bottom: int}, commercial: bool, blocks: list<array{top: string, bottom: string}>}
     */
    public function planLayout(): array
    {
        $saved = (array) ($this->plan_layout ?? []);
        $count = $this->relationLoaded('plots') ? $this->plots->count() : $this->plots()->count();
        $perRow = max(2, min(8, (int) ($saved['per_row'] ?? 4)));
        $columns = max(1, min(6, (int) ($saved['columns'] ?? 3)));
        $rows = max(1, min(8, (int) ($saved['rows'] ?? max(1, (int) ceil($count / ($perRow * 2 * $columns))))));
        $blocks = [];
        for ($i = 0; $i < $columns * $rows; $i++) {
            $block = (array) ($saved['blocks'][$i] ?? []);
            $blocks[] = [
                'top' => in_array($block['top'] ?? 'plots', ['plots', ...self::AMENITIES], true) ? ($block['top'] ?? 'plots') : 'plots',
                'bottom' => in_array($block['bottom'] ?? 'plots', ['plots', ...self::AMENITIES], true) ? ($block['bottom'] ?? 'plots') : 'plots',
            ];
        }
        $width = fn (string $street, int $default) => in_array((int) ($saved['streets'][$street] ?? 0), self::STREET_WIDTHS, true) ? (int) $saved['streets'][$street] : $default;

        return [
            'columns' => $columns, 'rows' => $rows, 'per_row' => $perRow,
            'streets' => ['top' => $width('top', 20), 'middle' => $width('middle', 20), 'side' => $width('side', 15), 'bottom' => $width('bottom', 36)],
            'commercial' => (bool) ($saved['commercial'] ?? true),
            'blocks' => $blocks,
        ];
    }

    /** How many plots the plan template has room for. */
    public function planCapacity(): int
    {
        $layout = $this->planLayout();

        return array_sum(array_map(fn (array $block) => ($block['top'] === 'plots' ? $layout['per_row'] : 0) + ($block['bottom'] === 'plots' ? $layout['per_row'] : 0), $layout['blocks']));
    }

    /**
     * The plan drawn from its template: every street, plot and amenity as a rectangle in a drawing
     * (left to right, like a printed plan), plots given in order, top row then bottom, block by block.
     *
     * @return array{width: int, height: int, streets: list<array{x: float, y: float, w: float, h: float, label: string, vertical: bool}>, plots: list<array{plot: ProjectPlot|null, x: float, y: float, w: float, h: float}>, amenities: list<array{kind: string, x: float, y: float, w: float, h: float}>}
     */
    public function planDrawing(): array
    {
        $layout = $this->planLayout();
        /** @var Collection<int, ProjectPlot> $plots */
        $plots = ($this->relationLoaded('plots') ? $this->plots : $this->plots()->get())->values();
        [$margin, $plotWidth, $plotHeight, $road, $side] = [26, 86, 176, 52, 46];
        $blockWidth = $layout['per_row'] * $plotWidth;
        $width = $margin * 2 + $layout['columns'] * $blockWidth + ($layout['columns'] - 1) * $side;
        $height = $margin * 2 + ($layout['rows'] + 1) * $road + $layout['rows'] * $plotHeight * 2;
        $label = fn (int $metres, bool $commercial = false) => $commercial ? __('projects.plan.road', ['width' => $metres]) : __('projects.plan.street', ['width' => $metres]);

        $streets = [];
        for ($row = 0; $row <= $layout['rows']; $row++) {
            $metres = $row === 0 ? $layout['streets']['top'] : ($row === $layout['rows'] ? $layout['streets']['bottom'] : $layout['streets']['middle']);
            $streets[] = ['x' => $margin, 'y' => $margin + $row * ($road + $plotHeight * 2), 'w' => $width - $margin * 2, 'h' => $road,
                'label' => $label($metres, $row === $layout['rows'] && $layout['commercial']), 'vertical' => false];
        }
        $laid = [];
        $amenities = [];
        $next = 0;
        foreach ($layout['blocks'] as $index => $block) {
            $column = $index % $layout['columns'];
            $row = intdiv($index, $layout['columns']);
            $left = $margin + $column * ($blockWidth + $side);
            $top = $margin + $road + $row * ($road + $plotHeight * 2);
            if ($column > 0 && $row === 0) {
                $streets[] = ['x' => $left - $side, 'y' => $margin + $road, 'w' => $side, 'h' => $height - $margin * 2 - $road * 2,
                    'label' => $label($layout['streets']['side']), 'vertical' => true];
            }
            foreach (['top' => 0, 'bottom' => 1] as $half => $offset) {
                $y = $top + $offset * $plotHeight;
                if ($block[$half] !== 'plots') {
                    $amenities[] = ['kind' => $block[$half], 'x' => $left, 'y' => $y, 'w' => $blockWidth, 'h' => $plotHeight];

                    continue;
                }
                for ($i = 0; $i < $layout['per_row']; $i++) {
                    $laid[] = ['plot' => $plots->get($next++), 'x' => $left + $i * $plotWidth, 'y' => $y, 'w' => $plotWidth, 'h' => $plotHeight];
                }
            }
        }

        return ['width' => $width, 'height' => $height, 'streets' => $streets, 'plots' => $laid, 'amenities' => $amenities];
    }

    /**
     * The plan as rows and cells for a printed table (the PDF): the same template as planDrawing().
     *
     * @return list<array{kind: 'street', label: string}|array{kind: 'blocks', halves: list<list<array{kind: string, plot?: ProjectPlot|null}>>, half: string}>
     */
    public function planTable(): array
    {
        $layout = $this->planLayout();
        $plots = ($this->relationLoaded('plots') ? $this->plots : $this->plots()->get())->values();
        $label = fn (int $metres, bool $commercial = false) => $commercial ? __('projects.plan.road', ['width' => $metres]) : __('projects.plan.street', ['width' => $metres]);
        // Plots go block by block (top row, then bottom), as on the drawing.
        $next = 0;
        $filled = [];
        foreach ($layout['blocks'] as $index => $block) {
            foreach (['top', 'bottom'] as $half) {
                $filled[$index][$half] = [];
                if ($block[$half] === 'plots') {
                    for ($i = 0; $i < $layout['per_row']; $i++) {
                        $filled[$index][$half][] = ['kind' => 'plot', 'plot' => $plots->get($next++)];
                    }
                } else {
                    $filled[$index][$half][] = ['kind' => $block[$half]];
                }
            }
        }
        $table = [['kind' => 'street', 'label' => $label($layout['streets']['top'])]];
        for ($row = 0; $row < $layout['rows']; $row++) {
            foreach (['top', 'bottom'] as $half) {
                $cells = [];
                for ($column = 0; $column < $layout['columns']; $column++) {
                    $cells[] = $filled[$row * $layout['columns'] + $column][$half];
                }
                $table[] = ['kind' => 'blocks', 'half' => $half, 'halves' => $cells];
            }
            $last = $row === $layout['rows'] - 1;
            $table[] = ['kind' => 'street', 'label' => $label($last ? $layout['streets']['bottom'] : $layout['streets']['middle'], $last && $layout['commercial'])];
        }

        return $table;
    }
}
