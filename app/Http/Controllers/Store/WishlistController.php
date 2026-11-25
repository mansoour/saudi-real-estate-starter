<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\WishlistItem;
use App\Settings\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Products a member saved for later (Store → Settings can switch the wishlist off). */
class WishlistController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless((bool) app(SettingsService::class)->get('store.wishlist'), 404);

        return view('store.wishlist', [
            'items' => WishlistItem::query()->where('user_id', $request->user()->id)->with(['product.images', 'product.variants'])->latest('id')->get()
                ->filter(fn (WishlistItem $item) => $item->product?->isVisible()),
        ]);
    }

    public function toggle(Request $request, Product $product): RedirectResponse|JsonResponse
    {
        abort_unless((bool) app(SettingsService::class)->get('store.wishlist') && $product->isVisible(), 404);
        $existing = WishlistItem::query()->where('user_id', $request->user()->id)->where('product_id', $product->id)->first();
        $existing ? $existing->delete() : WishlistItem::query()->create(['user_id' => $request->user()->id, 'product_id' => $product->id]);

        return $request->expectsJson() ? response()->json(['data' => ['saved' => $existing === null]]) : back();
    }
}
