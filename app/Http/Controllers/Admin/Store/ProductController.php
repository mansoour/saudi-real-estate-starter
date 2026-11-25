<?php

namespace App\Http\Controllers\Admin\Store;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StoreBrand;
use App\Models\StoreCategory;
use App\Services\Audit\AuditLogger;
use App\Settings\SettingsService;
use App\Support\CsvCell;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Products for staff: the list (search, status, type, category, stock), and each product's
 * details: names and descriptions in every language, price, stock, shipping weight, digital
 * delivery, search appearance. Pictures, options and variants, files and keys have their own
 * forms on the product's page (ProductPartsController). A product that was ordered is archived,
 * never deleted, so its orders keep their link.
 */
class ProductController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request, SettingsService $settings): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(Product::STATUSES)],
            'type' => ['nullable', Rule::in(Product::TYPES)],
            'category' => ['nullable', 'integer'],
            'stock' => ['nullable', Rule::in(['low', 'out'])],
        ]);

        return view('admin.store.products.index', [
            'products' => $this->filtered($filters, (int) $settings->get('store.low_stock'))->with(['images', 'category', 'variants'])->orderByDesc('id')->paginate(30)->withQueryString(),
            'filters' => $filters,
            'categories' => StoreCategory::query()->ordered()->get(),
            'counts' => ['active' => Product::query()->where('status', 'active')->count(), 'draft' => Product::query()->where('status', 'draft')->count(), 'all' => Product::query()->count()],
            'threshold' => (int) $settings->get('store.low_stock'),
        ]);
    }

    public function export(Request $request, SettingsService $settings): StreamedResponse
    {
        $products = $this->filtered($request->only(['q', 'status', 'type', 'category', 'stock']), (int) $settings->get('store.low_stock'))->with(['category', 'variants'])->orderBy('id')->get();

        return response()->streamDownload(function () use ($products): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn (string $column) => __('store.admin.products.export.'.$column), ['id', 'sku', 'name_en', 'name_ar', 'type', 'status', 'category', 'price', 'compare_at', 'cost', 'stock', 'sold']));
            foreach ($products as $product) {
                fputcsv($out, array_map(fn ($value) => CsvCell::safe((string) $value), [
                    $product->id, $product->sku, $product->name['en'] ?? '', $product->name['ar'] ?? '', __('store.types.'.$product->type), __('store.product_statuses.'.$product->status),
                    $product->category?->localized('name'), $product->price, $product->compare_at_price, $product->cost_price,
                    $product->track_stock ? ($product->variants->isNotEmpty() ? $product->variants->sum('stock') : $product->stock) : '', $product->sold_count,
                ]));
            }
            fclose($out);
        }, 'products-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function create(Request $request): View
    {
        return view('admin.store.products.form', $this->formData(new Product([
            'type' => $request->query('type') === Product::DIGITAL ? Product::DIGITAL : Product::PHYSICAL,
            'status' => 'draft',
            'track_stock' => $request->query('type') !== Product::DIGITAL,
            'is_taxable' => true,
            'delivery_mode' => $request->query('type') === Product::DIGITAL ? 'download' : null,
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        $product = new Product;
        $this->save($request, $product);
        $this->audit->record('store.product_created', $product, ['slug' => $product->slug]);

        return redirect()->route('admin.store.products.edit', $product)->with('status', 'created');
    }

    public function edit(Product $product): View
    {
        $product->load(['images', 'options.values', 'variants', 'files', 'category']);

        return view('admin.store.products.form', [
            ...$this->formData($product),
            'keys' => $product->licenseKeys()->with('orderItem.order')->latest('id')->limit(50)->get(),
            'keysLeft' => $product->licenseKeys()->whereNull('order_item_id')->count(),
            'keysUsed' => $product->licenseKeys()->whereNotNull('order_item_id')->count(),
            'movements' => $product->stockMovements()->with(['order', 'actor:id,name', 'variant'])->latest('id')->limit(15)->get(),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $this->save($request, $product);
        $this->audit->record('store.product_updated', $product, ['slug' => $product->slug]);

        return redirect()->route('admin.store.products.edit', $product)->with('status', 'saved');
    }

    /** A copy to start from: a draft with the same details and pictures' places (no stock, keys or files). */
    public function duplicate(Product $product): RedirectResponse
    {
        $copy = $product->replicate(['sold_count', 'rating_average', 'rating_count', 'search_text']);
        $copy->fill([
            'status' => 'draft',
            'slug' => Str::limit($product->slug, 150, '').'-'.Str::lower(Str::random(4)),
            'sku' => null,
            'stock' => 0,
            'name' => collect((array) $product->name)->map(fn ($name) => __('store.admin.products.copy_of', ['name' => $name]))->all(),
        ])->save();
        $this->audit->record('store.product_duplicated', $copy, ['from' => $product->id]);

        return redirect()->route('admin.store.products.edit', $copy)->with('status', 'duplicated');
    }

    public function destroy(Product $product): RedirectResponse
    {
        if ($product->orderItems()->exists()) {
            $product->update(['status' => 'archived']);

            return redirect()->route('admin.store.products.index')->with('status', 'archived');
        }
        $this->audit->record('store.product_deleted', $product, ['slug' => $product->slug]);
        $product->delete();

        return redirect()->route('admin.store.products.index')->with('status', 'deleted');
    }

    private function save(Request $request, Product $product): void
    {
        $request->merge(['slug' => Str::slug((string) ($request->input('slug') ?: ($request->input('name.en') ?: Str::random(8))))]);
        $digital = $request->input('type') === Product::DIGITAL;
        $data = $request->validate([
            'type' => ['required', Rule::in(Product::TYPES)],
            'status' => ['required', Rule::in(Product::STATUSES)],
            'slug' => ['required', 'string', 'max:160', 'regex:/^[a-z0-9-]+$/', Rule::unique('products', 'slug')->ignore($product->id)],
            ...Product::localizedRules('name', max: 200),
            ...Product::localizedRules('summary', required: false, max: 500),
            ...Product::localizedRules('description', required: false, max: 20000),
            ...Product::localizedRules('delivery_text', required: false, max: 5000),
            ...Product::localizedRules('seo_title', required: false, max: 70),
            ...Product::localizedRules('seo_description', required: false, max: 170),
            'category_id' => ['nullable', 'integer', Rule::exists('store_categories', 'id')],
            'brand_id' => ['nullable', 'integer', Rule::exists('store_brands', 'id')],
            'sku' => ['nullable', 'string', 'max:64', Rule::unique('products', 'sku')->ignore($product->id)],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'compare_at_price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'cost_price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'is_taxable' => ['boolean'],
            'track_stock' => ['boolean'],
            'stock' => ['nullable', 'integer', 'min:-99999', 'max:9999999'],
            'allow_backorder' => ['boolean'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'weight_grams' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'max_per_order' => ['nullable', 'integer', 'min:1', 'max:999'],
            'delivery_mode' => [$digital ? 'required' : 'nullable', Rule::in(Product::DELIVERY_MODES)],
            'download_limit' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'download_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'is_featured' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'published_at' => ['nullable', 'date'],
        ]);
        $isNew = ! $product->exists;
        $newStock = (int) ($data['stock'] ?? 0);
        $product->fill([
            ...collect($data)->except(['stock'])->all(),
            'is_taxable' => $request->boolean('is_taxable'),
            'track_stock' => ! $digital && $request->boolean('track_stock'),
            'allow_backorder' => $request->boolean('allow_backorder'),
            'is_featured' => $request->boolean('is_featured'),
            'delivery_mode' => $digital ? $data['delivery_mode'] : null,
            'weight_grams' => $digital ? null : ($data['weight_grams'] ?? null),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'published_at' => filled($data['published_at'] ?? null) ? Carbon::parse($data['published_at'], config('saas.business_timezone'))->utc() : ($product->published_at ?? ($data['status'] === 'active' ? now() : null)),
        ]);
        if ($isNew) {
            $product->stock = $product->track_stock ? $newStock : 0;
        }
        $product->save();
        // Stock of an existing product changes through a counted adjustment (with its reason), not this form.
        if ($isNew && $product->track_stock && $newStock !== 0) {
            $product->stockMovements()->create(['change' => $newStock, 'stock_after' => $newStock, 'reason' => 'restock', 'actor_id' => $request->user()->id, 'note' => null]);
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Product>
     */
    private function filtered(array $filters, int $threshold): Builder
    {
        $search = mb_strtolower(trim((string) ($filters['q'] ?? '')));

        return Product::query()
            ->when($search !== '', fn (Builder $q) => $q->where('search_text', 'like', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%'))
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $q->where('status', $status))
            ->when($filters['type'] ?? null, fn (Builder $q, $type) => $q->where('type', $type))
            ->when($filters['category'] ?? null, fn (Builder $q, $category) => $q->where('category_id', $category))
            ->when(($filters['stock'] ?? null) === 'out', fn (Builder $q) => $q->where('track_stock', true)->where('stock', '<=', 0)->whereDoesntHave('variants'))
            ->when(($filters['stock'] ?? null) === 'low', fn (Builder $q) => $q->where('track_stock', true)->whereRaw('stock <= COALESCE(low_stock_threshold, ?)', [$threshold])->whereDoesntHave('variants'));
    }

    /** @return array<string, mixed> */
    private function formData(Product $product): array
    {
        return [
            'product' => $product,
            'categories' => StoreCategory::query()->with('parent')->ordered()->get(),
            'brands' => StoreBrand::query()->orderBy('sort_order')->get(),
        ];
    }
}
