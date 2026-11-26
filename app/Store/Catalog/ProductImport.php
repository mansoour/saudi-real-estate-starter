<?php

namespace App\Store\Catalog;

use App\Models\Product;
use App\Models\StoreBrand;
use App\Models\StoreCategory;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Store\Inventory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Products from a CSV file (Catalog → Products → Import): read and checked first, row by row,
 * then applied once staff confirm. A row whose SKU is already a product's changes that product,
 * and only in the cells it fills (an empty cell leaves the field as it is); any other row adds a
 * product (a draft unless its status says otherwise). Categories and brands are matched by
 * their address (slug) or their name in any language. A stock change is counted like one made
 * by hand, with its reason. Products with options (variants) are left to the product page.
 */
class ProductImport
{
    /** The columns read, in the template's order. */
    public const COLUMNS = [
        'sku', 'name_en', 'name_ar', 'summary_en', 'summary_ar', 'type', 'status', 'category', 'brand',
        'price', 'compare_at_price', 'cost_price', 'stock', 'track_stock', 'weight_grams', 'is_taxable', 'is_featured', 'delivery_mode',
    ];

    public const MAX_ROWS = 2000;

    private const YES = ['1', 'yes', 'y', 'true', 'نعم'];

    private const NO = ['0', 'no', 'n', 'false', 'لا'];

    /** @var array<string, int> a category's slug or name (lower case) => its id */
    private array $categories = [];

    /** @var array<string, int> */
    private array $brands = [];

    public function __construct(private readonly Inventory $inventory, private readonly AuditLogger $audit) {}

    /**
     * Reads and checks a file: each row with what it will do (create or update) and its
     * problems; or the file's own problem (no header, too many rows…).
     *
     * @return array{error: ?string, rows: list<array{line: int, action: string, product_id: ?int, label: string, values: array<string, mixed>, errors: list<string>}>, ignored: list<string>}
     */
    public function read(string $path): array
    {
        $lines = $this->csv($path);
        if ($lines === []) {
            return ['error' => 'empty', 'rows' => [], 'ignored' => []];
        }
        $header = array_map(fn ($cell) => Str::lower(trim((string) $cell)), array_shift($lines));
        if (! in_array('sku', $header, true) && ! in_array('name_en', $header, true)) {
            return ['error' => 'header', 'rows' => [], 'ignored' => []];
        }
        if (count($lines) > self::MAX_ROWS) {
            return ['error' => 'too_many', 'rows' => [], 'ignored' => []];
        }
        $this->loadLookups();

        $rows = [];
        $skus = [];
        foreach ($lines as $index => $cells) {
            if (array_filter($cells, fn ($cell) => trim((string) $cell) !== '') === []) {
                continue;
            }
            $cells = array_combine($header, array_pad(array_slice($cells, 0, count($header)), count($header), ''));
            $row = $this->check(array_map(fn ($value) => trim((string) $value), array_intersect_key($cells, array_flip(self::COLUMNS))), $index + 2);
            $sku = Str::lower((string) ($row['values']['sku'] ?? ''));
            if ($sku !== '' && isset($skus[$sku])) {
                $row['errors'][] = __('store.admin.import.errors.sku_twice', ['line' => $skus[$sku]]);
            }
            $skus[$sku] ??= $row['line'];
            $rows[] = $row;
        }

        return ['error' => $rows === [] ? 'empty' : null, 'rows' => $rows, 'ignored' => array_values(array_diff(array_filter($header), self::COLUMNS))];
    }

    /**
     * Applies the rows without problems. Returns how many products were added and changed.
     *
     * @param  list<array{line: int, action: string, product_id: ?int, label: string, values: array<string, mixed>, errors: list<string>}>  $rows
     * @return array{created: int, updated: int}
     */
    public function apply(array $rows, User $staff): array
    {
        $counts = ['created' => 0, 'updated' => 0];
        foreach ($rows as $row) {
            if ($row['errors'] !== []) {
                continue;
            }
            DB::transaction(function () use ($row, $staff, &$counts): void {
                $values = $row['values'];
                $stock = array_key_exists('stock', $values) ? (int) $values['stock'] : null;
                unset($values['stock']);
                $product = $row['product_id'] !== null ? Product::query()->lockForUpdate()->find($row['product_id']) : null;
                if ($row['action'] === 'update' && $product === null) {
                    return;
                }
                $product ??= new Product(['status' => 'draft', 'type' => Product::PHYSICAL, 'is_taxable' => true, 'track_stock' => true, 'stock' => 0]);
                $this->fill($product, $values);
                $product->save();
                // Stock: counted like a change by hand (a delivery for a new product, a count for one that exists).
                if ($stock !== null && $product->track_stock && ! $product->hasVariants() && $stock !== (int) $product->stock) {
                    $this->inventory->adjust($product, null, $stock - (int) $product->stock, $row['action'] === 'create' ? 'restock' : 'correction', $staff, __('store.admin.import.stock_note'));
                }
                $counts[$row['action'] === 'create' ? 'created' : 'updated']++;
            });
        }
        $this->audit->record('store.products_imported', null, $counts, actor: $staff);

        return $counts;
    }

    /** The template to fill in: the columns and one fictional example. */
    public function template(): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, self::COLUMNS);
        fputcsv($out, ['DEMO-MUG-1', 'Fictional mug', 'كوب تجريبي', 'A fictional mug for the demo store.', 'كوب تجريبي للمتجر.', 'physical', 'draft', '', '', '45.00', '', '20.00', '12', 'yes', '350', 'yes', 'no', '']);
        rewind($out);

        return (string) stream_get_contents($out);
    }

    /**
     * One row checked: what it will do and its problems.
     *
     * @param  array<string, string>  $cells
     * @return array{line: int, action: string, product_id: ?int, label: string, values: array<string, mixed>, errors: list<string>}
     */
    private function check(array $cells, int $line): array
    {
        $existing = filled($cells['sku'] ?? null) ? Product::query()->where('sku', $cells['sku'])->first() : null;
        $action = $existing ? 'update' : 'create';
        $cells = array_filter($cells, fn ($value) => $value !== '');
        $errors = [];

        $values = [];
        foreach (['sku', 'price', 'compare_at_price', 'cost_price', 'stock', 'weight_grams', 'delivery_mode'] as $field) {
            if (isset($cells[$field])) {
                $values[$field] = $cells[$field];
            }
        }
        foreach (['type', 'status'] as $field) {
            if (isset($cells[$field])) {
                $values[$field] = Str::lower($cells[$field]);
            }
        }
        foreach (['name', 'summary'] as $field) {
            foreach (['en', 'ar'] as $locale) {
                if (isset($cells[$field.'_'.$locale])) {
                    $values[$field][$locale] = $cells[$field.'_'.$locale];
                }
            }
        }
        foreach (['track_stock', 'is_taxable', 'is_featured'] as $field) {
            if (isset($cells[$field])) {
                $answer = Str::lower($cells[$field]);
                in_array($answer, self::YES, true) || in_array($answer, self::NO, true)
                    ? $values[$field] = in_array($answer, self::YES, true)
                    : $errors[] = __('store.admin.import.errors.yes_no', ['column' => $field]);
            }
        }
        foreach (['category' => $this->categories, 'brand' => $this->brands] as $field => $lookup) {
            if (isset($cells[$field])) {
                $id = $lookup[Str::lower($cells[$field])] ?? null;
                $id !== null ? $values[$field.'_id'] = $id : $errors[] = __('store.admin.import.errors.unknown_'.$field, ['name' => $cells[$field]]);
            }
        }

        $validator = Validator::make($values, [
            'sku' => ['nullable', 'string', 'max:64'],
            'name.en' => [$action === 'create' ? 'required' : 'sometimes', 'string', 'max:200'],
            'name.ar' => ['sometimes', 'string', 'max:200'],
            'summary.*' => ['string', 'max:500'],
            'type' => ['sometimes', Rule::in(Product::TYPES)],
            'status' => ['sometimes', Rule::in(Product::STATUSES)],
            'price' => [$action === 'create' ? 'required' : 'sometimes', 'numeric', 'min:0', 'max:9999999'],
            'compare_at_price' => ['sometimes', 'numeric', 'min:0', 'max:9999999'],
            'cost_price' => ['sometimes', 'numeric', 'min:0', 'max:9999999'],
            'stock' => ['sometimes', 'integer', 'min:0', 'max:9999999'],
            'weight_grams' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'delivery_mode' => ['sometimes', Rule::in(Product::DELIVERY_MODES)],
        ], [], collect(self::COLUMNS)->mapWithKeys(fn (string $column) => [str_replace(['name_', 'summary_'], ['name.', 'summary.'], $column) => $column])->all());
        $errors = [...$errors, ...$validator->errors()->all()];
        if ($existing?->hasVariants() && isset($values['stock'])) {
            $errors[] = __('store.admin.import.errors.variants_stock');
        }

        return [
            'line' => $line,
            'action' => $action,
            'product_id' => $existing?->id,
            'label' => (string) ($values['name']['en'] ?? $values['name']['ar'] ?? $existing?->localized('name') ?? ($values['sku'] ?? '')),
            'values' => $values,
            'errors' => array_values(array_unique($errors)),
        ];
    }

    /** @param  array<string, mixed>  $values */
    private function fill(Product $product, array $values): void
    {
        foreach (['name', 'summary'] as $field) {
            if (isset($values[$field])) {
                $values[$field] = [...(array) $product->{$field}, ...$values[$field]];
            }
        }
        $product->fill($values);
        $digital = $product->type === Product::DIGITAL;
        if ($digital) {
            $product->track_stock = false;
            $product->weight_grams = null;
            $product->delivery_mode ??= 'manual';
        } else {
            $product->delivery_mode = null;
        }
        if (! $product->exists) {
            $product->slug = $this->slug((string) ($product->name['en'] ?? $product->name['ar'] ?? Str::random(8)));
            $product->published_at = $product->status === 'active' ? now() : null;
        } elseif ($product->isDirty('status') && $product->status === 'active' && $product->published_at === null) {
            $product->published_at = now();
        }
    }

    private function slug(string $name): string
    {
        $base = Str::limit(Str::slug($name) ?: Str::lower(Str::random(8)), 150, '');
        $slug = $base;
        while (Product::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(4));
        }

        return $slug;
    }

    private function loadLookups(): void
    {
        $map = fn (Collection $records) => $records->flatMap(fn ($record) => collect([$record->slug, ...array_values((array) $record->name)])
            ->filter(fn ($key) => is_string($key) && trim($key) !== '')->mapWithKeys(fn (string $key) => [Str::lower(trim($key)) => $record->id]))->all();
        $this->categories = $map(StoreCategory::query()->get(['id', 'slug', 'name']));
        $this->brands = $map(StoreBrand::query()->get(['id', 'slug', 'name']));
    }

    /**
     * The file's rows, read with the separator it uses (Excel saves Arabic files with ";").
     *
     * @return list<list<string|null>>
     */
    private function csv(string $path): array
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            return [];
        }
        $first = (string) fgets($handle);
        $first = (string) preg_replace('/^\xEF\xBB\xBF/', '', $first);
        $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        rewind($handle);
        if (fread($handle, 3) !== "\xEF\xBB\xBF") {
            rewind($handle);
        }
        $rows = [];
        while (($cells = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            if ($cells !== [null]) {
                $rows[] = $cells;
            }
            if (count($rows) > self::MAX_ROWS + 1) {
                break;
            }
        }
        fclose($handle);

        return $rows;
    }
}
