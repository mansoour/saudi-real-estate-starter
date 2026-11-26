<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Store\Cart\CartService;
use App\Store\Checkout\Totals;
use App\Store\Coupons;
use App\Store\Store;
use App\Store\StoreException;
use App\Support\Tracking;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The cart: its lines with today's prices, quantities, and a coupon code. */
class CartController extends Controller
{
    public function __construct(private readonly CartService $carts, private readonly Store $store) {}

    public function show(Request $request, Totals $totals, Coupons $coupons): View
    {
        $cart = $this->carts->current($request);
        $lines = $this->carts->lines($cart);
        $coupon = $cart?->coupon_code ? $coupons->find($cart->coupon_code) : null;
        $couponProblem = $coupon ? $coupons->problem($coupon, $lines, $request->user()?->email, $request->user()?->id) : null;

        return view('store.cart', [
            'cart' => $cart,
            'lines' => $lines,
            'coupon' => $couponProblem === null ? $coupon : null,
            'couponProblem' => $couponProblem,
            'totals' => $totals->calculate($lines, $couponProblem === null ? $coupon : null),
            'minimum' => (int) $this->store->get('min_order'),
        ]);
    }

    public function add(Request $request): RedirectResponse|JsonResponse
    {
        abort_if($this->store->catalogOnly(), 404);
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'variant_id' => ['nullable', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:'.CartService::MAX_QUANTITY],
        ]);
        $product = Product::query()->findOrFail($data['product_id']);
        $variant = isset($data['variant_id']) ? ProductVariant::query()->where('product_id', $product->id)->findOrFail($data['variant_id']) : null;

        try {
            $this->carts->add($this->carts->current($request, create: true), $product, $variant, (int) ($data['quantity'] ?? 1));
        } catch (StoreException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['error' => ['code' => $exception->reason, 'message' => $exception->text()]], 422);
            }

            return back()->withErrors(['cart' => $exception->text()]);
        }
        app(Tracking::class)->addToCart($product, $variant, (int) ($data['quantity'] ?? 1));
        $count = $this->carts->count($this->carts->current($request));
        if ($request->expectsJson()) {
            return response()->json(['data' => ['count' => $count]]);
        }

        return $request->boolean('buy_now')
            ? redirect()->route('store.checkout')
            : back()->with('cart-added', (string) $product->localized('name'));
    }

    public function update(Request $request, CartItem $item): RedirectResponse
    {
        $cart = $this->carts->current($request);
        abort_if($cart === null, 404);
        $this->carts->update($cart, $item, (int) $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:'.CartService::MAX_QUANTITY]])['quantity']);

        return redirect()->route('cart.show');
    }

    public function remove(Request $request, CartItem $item): RedirectResponse
    {
        $cart = $this->carts->current($request);
        abort_if($cart === null, 404);
        $this->carts->remove($cart, $item);

        return redirect()->route('cart.show');
    }

    public function applyCoupon(Request $request, Coupons $coupons): RedirectResponse
    {
        $code = (string) $request->validate(['code' => ['required', 'string', 'max:40']])['code'];
        $cart = $this->carts->current($request, create: true);
        $coupon = $coupons->find($code);
        $problem = $coupon === null ? 'unknown' : $coupons->problem($coupon, $this->carts->lines($cart), $request->user()?->email, $request->user()?->id);
        if ($problem !== null) {
            return redirect()->route('cart.show')->withErrors(['code' => __('store.errors.coupon_'.$problem)])->withInput();
        }
        $cart->update(['coupon_code' => $coupon->code]);

        return redirect()->route('cart.show')->with('cart-status', 'coupon-applied');
    }

    public function removeCoupon(Request $request): RedirectResponse
    {
        $this->carts->current($request)?->update(['coupon_code' => null]);

        return redirect()->route('cart.show');
    }
}
