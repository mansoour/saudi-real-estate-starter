<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Http\Resources\ProductResource;
use App\Models\Order;
use App\Models\Product;
use App\Models\StoreCategory;
use App\Store\Store;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The store for apps: the catalog (products on sale, a product, categories) for anyone, and a
 * member's own orders. Ordering happens on the website's checkout.
 */
class StoreController extends Controller
{
    public function products(Request $request): AnonymousResourceCollection
    {
        $this->open();
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'category' => ['nullable', 'string', 'max:120'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);
        $category = isset($data['category']) ? StoreCategory::query()->where('slug', $data['category'])->where('is_active', true)->first() : null;
        $search = mb_strtolower(trim((string) ($data['q'] ?? '')));

        return ProductResource::collection(Product::query()->visible()->with(['images', 'category', 'variants'])
            ->when($category, fn ($q) => $q->whereIn('category_id', $category->familyIds()))
            ->when($search !== '', fn ($q) => $q->where('search_text', 'like', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%'))
            ->orderByDesc('is_featured')->orderBy('sort_order')->orderByDesc('id')
            ->paginate((int) ($data['per_page'] ?? 24)));
    }

    public function product(string $slug): ProductResource
    {
        $this->open();
        $product = Product::query()->visible()->where('slug', $slug)->with(['images', 'category', 'options.values', 'variants' => fn ($q) => $q->where('is_active', true)])->first();
        if ($product === null) {
            throw new ApiException('not_found', 404);
        }

        return new ProductResource($product);
    }

    public function categories(): JsonResponse
    {
        $this->open();

        return response()->json(['data' => StoreCategory::query()->where('is_active', true)->ordered()->get()->map(fn (StoreCategory $category) => [
            'slug' => $category->slug, 'name' => $category->localized('name'), 'parent' => $category->parent?->slug,
        ])->values()]);
    }

    public function orders(Request $request): AnonymousResourceCollection
    {
        return OrderResource::collection(Order::query()->where('user_id', $request->user()->id)->with('items')->latest('id')->paginate(20));
    }

    /** Another member's order (or one that does not exist) answers 404. */
    public function order(Request $request, string $number): OrderResource
    {
        $order = Order::query()->where('user_id', $request->user()->id)->where('number', $number)->with(['items', 'shipments'])->first();
        if ($order === null) {
            throw new ApiException('not_found', 404);
        }

        return new OrderResource($order);
    }

    private function open(): void
    {
        if (! app(Store::class)->enabled()) {
            throw new ApiException('not_found', 404);
        }
    }
}
