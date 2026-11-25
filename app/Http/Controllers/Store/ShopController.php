<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductReview;
use App\Models\StoreBrand;
use App\Models\StoreCategory;
use App\Models\WishlistItem;
use App\Store\Store;
use App\Support\OptimizedImage;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * The shop: every product on sale with search, filters (category, brand, type, price, in
 * stock) and sorting; a category's or brand's shelf; a product's page with its pictures,
 * options, reviews and related products; and the pictures themselves.
 */
class ShopController extends Controller
{
    public const SORTS = ['featured', 'newest', 'price_low', 'price_high', 'best_selling', 'top_rated'];

    public function __construct(private readonly Store $store) {}

    public function index(Request $request): View
    {
        return $this->listing($request);
    }

    public function category(Request $request, string $slug): View
    {
        $category = StoreCategory::query()->where('slug', $slug)->where('is_active', true)->firstOrFail();

        return $this->listing($request, $category);
    }

    public function brand(Request $request, string $slug): View
    {
        $brand = StoreBrand::query()->where('slug', $slug)->where('is_active', true)->firstOrFail();

        return $this->listing($request, brand: $brand);
    }

    public function product(Request $request, string $slug): View
    {
        $product = Product::query()->visible()->where('slug', $slug)
            ->with(['images', 'options.values', 'variants' => fn ($q) => $q->where('is_active', true), 'category.parent', 'brand'])->firstOrFail();

        $reviews = ProductReview::query()->where('product_id', $product->id)->where('status', 'approved')->with('user:id,name')->latest()->limit(20)->get();
        $user = $request->user();
        $mine = $user ? ProductReview::query()->where('product_id', $product->id)->where('user_id', $user->id)->first() : null;
        $bought = $user !== null && $product->orderItems()->whereHas('order', fn ($q) => $q->where('user_id', $user->id)->whereIn('payment_status', ['paid', 'partially_refunded']))->exists();

        $related = Product::query()->visible()->whereKeyNot($product->id)->with('images', 'variants')
            ->when($product->category_id, fn ($q) => $q->where('category_id', $product->category_id))
            ->orderByDesc('is_featured')->orderByDesc('sold_count')->limit(4)->get();

        return view('store.product', [
            'product' => $product,
            'variants' => $product->variants->map(fn ($variant) => [
                'id' => $variant->id,
                'values' => array_map('intval', $variant->option_value_ids ?? []),
                'price' => $variant->effectivePrice(),
                'compare' => $variant->compare_at_price !== null ? (float) $variant->compare_at_price : null,
                'available' => $product->available($variant),
                'image' => $variant->image?->url(800),
                'sku' => $variant->sku,
            ])->values(),
            'reviews' => $reviews,
            'myReview' => $mine,
            'canReview' => $bought && (bool) $this->store->get('reviews'),
            'inWishlist' => $user !== null && WishlistItem::query()->where('user_id', $user->id)->where('product_id', $product->id)->exists(),
            'related' => $related,
            'showStock' => (bool) $this->store->get('show_stock'),
            'lowStock' => (int) $this->store->get('low_stock'),
        ]);
    }

    public function image(Request $request, ProductImage $image, string $file): Response
    {
        abort_unless(basename($image->path) === $file && Storage::disk(Product::DISK)->exists($image->path), 404);

        return $this->picture($image->path, $request);
    }

    public function categoryImage(Request $request, StoreCategory $category): Response
    {
        abort_unless($category->image_path && Storage::disk(Product::DISK)->exists($category->image_path), 404);

        return $this->picture($category->image_path, $request);
    }

    public function brandLogo(Request $request, StoreBrand $brand): Response
    {
        abort_unless($brand->logo_path && Storage::disk(Product::DISK)->exists($brand->logo_path), 404);

        return $this->picture($brand->logo_path, $request);
    }

    private function picture(string $path, Request $request): Response
    {
        return app(OptimizedImage::class)->response(Storage::disk(Product::DISK), $path, [
            'Content-Type' => ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'][strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'application/octet-stream',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ], in_array($request->integer('w'), [480, 800], true) ? $request->integer('w') : null);
    }

    private function listing(Request $request, ?StoreCategory $category = null, ?StoreBrand $brand = null): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:'.implode(',', self::SORTS)],
            'type' => ['nullable', 'in:'.implode(',', Product::TYPES)],
            'brand' => ['nullable', 'integer'],
            'min' => ['nullable', 'numeric', 'min:0'],
            'max' => ['nullable', 'numeric', 'min:0'],
            'in_stock' => ['nullable', 'boolean'],
            'sale' => ['nullable', 'boolean'],
        ]);
        $sort = $filters['sort'] ?? 'featured';
        $search = trim((string) ($filters['q'] ?? ''));

        $products = Product::query()->visible()->with(['images', 'variants' => fn ($q) => $q->where('is_active', true)])
            ->when($category, fn (Builder $q) => $q->whereIn('category_id', $category->familyIds()))
            ->when($brand, fn (Builder $q) => $q->where('brand_id', $brand->id))
            ->when(! $brand && ($filters['brand'] ?? null), fn (Builder $q) => $q->where('brand_id', $filters['brand']))
            ->when($filters['type'] ?? null, fn (Builder $q, $type) => $q->where('type', $type))
            ->when(isset($filters['min']), fn (Builder $q) => $q->where('price', '>=', (float) $filters['min']))
            ->when(isset($filters['max']), fn (Builder $q) => $q->where('price', '<=', (float) $filters['max']))
            ->when($filters['sale'] ?? false, fn (Builder $q) => $q->whereColumn('compare_at_price', '>', 'price'))
            ->when($filters['in_stock'] ?? false, fn (Builder $q) => $q->where(fn ($w) => $w->where('track_stock', false)->orWhere('allow_backorder', true)->orWhere('stock', '>', 0)->orWhereHas('variants', fn ($v) => $v->where('is_active', true)->where('stock', '>', 0))))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($search)).'%';
                $q->where('search_text', 'like', $like);
            })
            ->tap(fn (Builder $q) => match ($sort) {
                'newest' => $q->orderByDesc('published_at')->orderByDesc('id'),
                'price_low' => $q->orderBy('price')->orderBy('id'),
                'price_high' => $q->orderByDesc('price')->orderBy('id'),
                'best_selling' => $q->orderByDesc('sold_count')->orderBy('id'),
                'top_rated' => $q->orderByDesc('rating_average')->orderByDesc('rating_count'),
                default => $q->orderByDesc('is_featured')->orderBy('sort_order')->orderByDesc('id'),
            })
            ->paginate(24)->withQueryString();

        return view('store.index', [
            'products' => $products,
            'category' => $category,
            'brand' => $brand,
            'categories' => StoreCategory::query()->where('is_active', true)->whereNull('parent_id')->with(['children' => fn ($q) => $q->where('is_active', true)])->ordered()->get(),
            'brands' => StoreBrand::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'filters' => $filters,
            'sort' => $sort,
            'search' => $search,
        ]);
    }
}
