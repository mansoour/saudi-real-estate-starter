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

    /** What a plan cell can hold besides plots and streets. */
    public const AMENITIES = ['park', 'mosque', 'school', 'commercial', 'parking', 'playground', 'clubhouse', 'pool', 'sports', 'health', 'gate', 'utility', 'empty'];

    /** The largest plan grid, in rows and in columns. */
    public const GRID_MAX = 40;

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
     * The plan template (Admin → Projects → the plan): a grid staff paint cell by cell. Each cell
     * is bare ground (''), a plot ('p'), a street ('s20', its width in metres), a commercial road
     * ('r36') or an amenity ('park', 'mosque'…). Until staff paint one (or for a template saved in
     * the older blocks form), the grid is laid out in blocks of eight between streets.
     *
     * @return array{cols: int, rows: int, cells: list<list<string>>}
     */
    public function planGrid(): array
    {
        $saved = (array) ($this->plan_layout ?? []);
        if (isset($saved['cells']) && ($grid = self::normaliseGrid($saved)) !== null) {
            return $grid;
        }
        $count = $this->relationLoaded('plots') ? $this->plots->count() : $this->plots()->count();

        return self::gridFromBlocks($saved, $count);
    }

    /**
     * A grid checked cell by cell, or null when it is not a valid plan: 1 to GRID_MAX rows and
     * columns, every row as long as the first, every cell a known code.
     *
     * @return array{cols: int, rows: int, cells: list<list<string>>}|null
     */
    public static function normaliseGrid(mixed $grid): ?array
    {
        $cells = is_array($grid) ? ($grid['cells'] ?? null) : null;
        if (! is_array($cells) || $cells === [] || count($cells) > self::GRID_MAX) {
            return null;
        }
        $cells = array_values($cells);
        $cols = is_array($cells[0]) ? count($cells[0]) : 0;
        if ($cols < 1 || $cols > self::GRID_MAX) {
            return null;
        }
        $rows = [];
        foreach ($cells as $row) {
            if (! is_array($row) || count($row) !== $cols) {
                return null;
            }
            $codes = [];
            foreach (array_values($row) as $cell) {
                if (! is_string($cell) || ! self::isCellCode($cell)) {
                    return null;
                }
                $codes[] = $cell;
            }
            $rows[] = $codes;
        }

        return ['cols' => $cols, 'rows' => count($rows), 'cells' => $rows];
    }

    /** Whether $code is a cell the plan grid knows. */
    public static function isCellCode(string $code): bool
    {
        if ($code === '' || $code === 'p' || in_array($code, self::AMENITIES, true)) {
            return true;
        }

        return preg_match('/^[sr](\d+)$/', $code, $match) === 1 && in_array((int) $match[1], self::STREET_WIDTHS, true);
    }

    /**
     * The grid for a template in blocks: blocks across and down, each two rows of plots, any half
     * an amenity instead, with a street above, between and below the rows of blocks and a side
     * street between blocks. Used for new projects and for templates saved before the grid.
     *
     * @param  array<string, mixed>  $template
     * @return array{cols: int, rows: int, cells: list<list<string>>}
     */
    public static function gridFromBlocks(array $template, int $plotCount = 0): array
    {
        $perRow = max(1, min(8, (int) ($template['per_row'] ?? 4)));
        $columns = max(1, min(6, (int) ($template['columns'] ?? 3)));
        $rows = max(1, min(8, (int) ($template['rows'] ?? max(1, (int) ceil($plotCount / ($perRow * 2 * $columns))))));
        $width = fn (string $street, int $default) => in_array((int) ($template['streets'][$street] ?? 0), self::STREET_WIDTHS, true) ? (int) $template['streets'][$street] : $default;
        $commercial = (bool) ($template['commercial'] ?? true);
        $side = 's'.$width('side', 15);
        $cols = $columns * $perRow + $columns - 1;
        $line = fn (string $code) => array_fill(0, $cols, $code);

        $cells = [$line('s'.$width('top', 20))];
        for ($row = 0; $row < $rows; $row++) {
            foreach (['top', 'bottom'] as $half) {
                $cells[] = collect(range(0, $columns - 1))->flatMap(function (int $column) use ($template, $columns, $row, $half, $perRow, $side) {
                    $fill = (string) ($template['blocks'][$row * $columns + $column][$half] ?? 'plots');
                    $fill = in_array($fill, self::AMENITIES, true) ? $fill : 'p';

                    return [...($column > 0 ? [$side] : []), ...array_fill(0, $perRow, $fill)];
                })->all();
            }
            $last = $row === $rows - 1;
            $cells[] = $line($last ? ($commercial ? 'r' : 's').$width('bottom', 36) : 's'.$width('middle', 20));
        }

        return ['cols' => $cols, 'rows' => count($cells), 'cells' => $cells];
    }

    /** How many plots the plan has room for: its plot cells. */
    public function planCapacity(): int
    {
        return collect($this->planGrid()['cells'])->flatten()->filter(fn (string $cell) => $cell === 'p')->count();
    }

    /**
     * The plan drawn from its grid, for the page (SVG) and the PDF (a table): every street, plot
     * and amenity as a tile with its grid place (row, col, spans) and its box in the drawing.
     * A line made only of streets is drawn as narrow as its street; plots fill one cell each,
     * given in order block by block (a block is plots that touch), row by row inside it.
     * Touching cells of one amenity that make a rectangle become one tile with one label.
     *
     * @return array{width: float, height: float, colWidths: list<float>, rowHeights: list<float>, tiles: list<array{kind: string, row: int, col: int, rowspan: int, colspan: int, x: float, y: float, w: float, h: float, label?: string, road?: bool, vertical?: bool, amenity?: string, plot?: ProjectPlot|null}>}
     */
    public function planDrawing(): array
    {
        ['cols' => $cols, 'rows' => $rows, 'cells' => $cells] = $this->planGrid();
        /** @var Collection<int, ProjectPlot> $plots */
        $plots = ($this->relationLoaded('plots') ? $this->plots : $this->plots()->get())->values();
        [$margin, $cellWidth, $cellHeight] = [26, 86, 150];
        $isStreet = fn (string $cell) => preg_match('/^[sr]\d+$/', $cell) === 1;
        $metres = fn (string $cell) => (int) substr($cell, 1);
        $thickness = fn (int $width) => round(28 + $width * 1.2, 1);

        $thinRow = array_map(fn (array $row) => collect($row)->every($isStreet), $cells);
        $thinCol = array_map(fn (int $c) => collect($cells)->every(fn (array $row) => $isStreet($row[$c])), range(0, $cols - 1));
        $rowHeights = [];
        foreach ($cells as $r => $row) {
            if (! $thinRow[$r]) {
                $rowHeights[] = $cellHeight;

                continue;
            }
            $own = collect($row)->reject(fn ($cell, int $c) => $thinCol[$c]);
            $rowHeights[] = $thickness((int) ($own->isNotEmpty() ? $own : collect($row))->map($metres)->max());
        }
        $colWidths = [];
        foreach (range(0, $cols - 1) as $c) {
            if (! $thinCol[$c]) {
                $colWidths[] = $cellWidth;

                continue;
            }
            $column = collect($cells)->map(fn (array $row) => $row[$c]);
            $own = $column->reject(fn ($cell, int $r) => $thinRow[$r]);
            $colWidths[] = $thickness((int) ($own->isNotEmpty() ? $own : $column)->map($metres)->max());
        }
        $xs = [$margin];
        foreach ($colWidths as $w) {
            $xs[] = end($xs) + $w;
        }
        $ys = [$margin];
        foreach ($rowHeights as $h) {
            $ys[] = end($ys) + $h;
        }
        $box = fn (int $r, int $c, int $rowspan, int $colspan) => ['row' => $r, 'col' => $c, 'rowspan' => $rowspan, 'colspan' => $colspan,
            'x' => $xs[$c], 'y' => $ys[$r], 'w' => round($xs[$c + $colspan] - $xs[$c], 1), 'h' => round($ys[$r + $rowspan] - $ys[$r], 1)];
        // A street's label and whether it is a commercial road, from the code most of its cells hold.
        $street = function (array $codes) use ($metres): array {
            $code = (string) collect($codes)->countBy()->sortDesc()->keys()->first();
            $road = $code[0] === 'r';

            return ['label' => __($road ? 'projects.plan.road' : 'projects.plan.street', ['width' => $metres($code)]), 'road' => $road];
        };

        $tiles = [];
        $taken = [];
        // Streets: along each row first (a whole street row, or two or more cells of one street),
        // then down each column for what is left.
        foreach ($cells as $r => $row) {
            $c = 0;
            while ($c < $cols) {
                if (! $isStreet($row[$c])) {
                    $c++;

                    continue;
                }
                $end = $c;
                while ($end + 1 < $cols && $isStreet($row[$end + 1]) && ($thinRow[$r] || $row[$end + 1] === $row[$c])) {
                    $end++;
                }
                $run = array_slice($row, $c, $end - $c + 1);
                $acrossThin = ! $thinRow[$r] && collect(range($c, $end))->contains(fn (int $i) => $thinCol[$i]);
                if ($thinRow[$r] || ($end > $c && ! $acrossThin)) {
                    $tiles[] = ['kind' => 'street', ...$box($r, $c, 1, $end - $c + 1), ...$street($run), 'vertical' => false];
                    foreach (range($c, $end) as $i) {
                        $taken[$r][$i] = true;
                    }
                }
                $c = $end + 1;
            }
        }
        foreach (range(0, $cols - 1) as $c) {
            $r = 0;
            while ($r < $rows) {
                if (isset($taken[$r][$c]) || ! $isStreet($cells[$r][$c])) {
                    $r++;

                    continue;
                }
                $end = $r;
                while ($end + 1 < $rows && ! isset($taken[$end + 1][$c]) && $isStreet($cells[$end + 1][$c]) && ($thinCol[$c] || $cells[$end + 1][$c] === $cells[$r][$c])) {
                    $end++;
                }
                $tiles[] = ['kind' => 'street', ...$box($r, $c, $end - $r + 1, 1), ...$street(array_map(fn (int $i) => $cells[$i][$c], range($r, $end))), 'vertical' => true];
                foreach (range($r, $end) as $i) {
                    $taken[$i][$c] = true;
                }
                $r = $end + 1;
            }
        }

        // Amenities and blocks of plots: cells that touch, found by flood fill.
        $groups = [];
        $seen = [];
        foreach ($cells as $r => $row) {
            foreach ($row as $c => $cell) {
                if ($cell === '' || $isStreet($cell) || isset($seen[$r][$c])) {
                    continue;
                }
                $group = [];
                $stack = [[$r, $c]];
                $seen[$r][$c] = true;
                while ($stack !== []) {
                    [$y, $x] = array_pop($stack);
                    $group[] = [$y, $x];
                    foreach ([[1, 0], [-1, 0], [0, 1], [0, -1]] as [$dy, $dx]) {
                        [$ny, $nx] = [$y + $dy, $x + $dx];
                        if ($ny >= 0 && $ny < $rows && $nx >= 0 && $nx < $cols && ! isset($seen[$ny][$nx]) && $cells[$ny][$nx] === $cell) {
                            $seen[$ny][$nx] = true;
                            $stack[] = [$ny, $nx];
                        }
                    }
                }
                usort($group, fn (array $a, array $b) => $a <=> $b);
                $groups[] = ['code' => $cell, 'cells' => $group];
            }
        }
        $next = 0;
        foreach ($groups as ['code' => $code, 'cells' => $group]) {
            if ($code === 'p') {
                foreach ($group as [$r, $c]) {
                    $tiles[] = ['kind' => 'plot', ...$box($r, $c, 1, 1), 'plot' => $plots->get($next++)];
                }

                continue;
            }
            $top = min(array_column($group, 0));
            $bottom = max(array_column($group, 0));
            $left = min(array_column($group, 1));
            $right = max(array_column($group, 1));
            $label = $code === 'empty' ? '' : __('projects.plan.amenities.'.$code);
            if (count($group) === ($bottom - $top + 1) * ($right - $left + 1)) {
                $tiles[] = ['kind' => 'amenity', ...$box($top, $left, $bottom - $top + 1, $right - $left + 1), 'amenity' => $code, 'label' => $label];

                continue;
            }
            foreach ($group as $index => [$r, $c]) {
                $tiles[] = ['kind' => 'amenity', ...$box($r, $c, 1, 1), 'amenity' => $code, 'label' => $index === 0 ? $label : ''];
            }
        }

        return ['width' => end($xs) + $margin, 'height' => end($ys) + $margin, 'colWidths' => $colWidths, 'rowHeights' => $rowHeights, 'tiles' => $tiles];
    }
}
