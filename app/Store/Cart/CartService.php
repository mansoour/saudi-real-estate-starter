<?php

namespace App\Store\Cart;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Store\StoreException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * The visitor's cart: found by the token in its cookie, or the member's own. A visitor's
 * cart joins the member's when they sign in (same product and variant: the larger quantity).
 * Prices are always read from the catalog, never stored in the cart.
 */
class CartService
{
    public const COOKIE = 'store_cart';

    /** The cookie lasts 60 days. */
    private const COOKIE_MINUTES = 60 * 24 * 60;

    /** The most of one line a cart takes. */
    public const MAX_QUANTITY = 99;

    /** The cart for this request, created when $create (setting its cookie). */
    public function current(Request $request, bool $create = false): ?Cart
    {
        $user = $request->user();
        // The cookie, else this visit's session (a browser that refuses the cookie keeps its cart for the visit).
        $token = (string) ($request->cookie(self::COOKIE) ?: ($request->hasSession() ? $request->session()->get(self::COOKIE) : ''));
        $visitorCart = $token !== '' ? Cart::query()->where('token', $token)->first() : null;

        if ($user instanceof User) {
            $cart = Cart::query()->where('user_id', $user->id)->latest('id')->first();
            if ($visitorCart && $visitorCart->user_id === null) {
                $cart = $this->merge($visitorCart, $cart, $user);
            }
            if ($cart === null && $create) {
                $cart = Cart::query()->create(['token' => Str::random(40), 'user_id' => $user->id]);
            }

            return $cart;
        }

        if ($visitorCart && $visitorCart->user_id !== null) {
            // A member's cart is never opened from a signed-out browser.
            $visitorCart = null;
        }
        if ($visitorCart === null && $create) {
            $visitorCart = Cart::query()->create(['token' => Str::random(40)]);
            Cookie::queue(Cookie::make(self::COOKIE, $visitorCart->token, self::COOKIE_MINUTES, httpOnly: true, sameSite: 'lax'));
            if ($request->hasSession()) {
                $request->session()->put(self::COOKIE, $visitorCart->token);
            }
        }

        return $visitorCart;
    }

    /**
     * Adds a product (and its chosen variant), up to what is left.
     *
     * @throws StoreException when it can't be bought or none is left
     */
    public function add(Cart $cart, Product $product, ?ProductVariant $variant, int $quantity): CartItem
    {
        $this->assertBuyable($product, $variant);
        $item = $cart->items()->where('product_id', $product->id)->where('product_variant_id', $variant?->id)->first();
        $wanted = min(self::MAX_QUANTITY, ($item?->quantity ?? 0) + max(1, $quantity));
        $allowed = $this->allowed($product, $variant, $wanted);
        if ($allowed < 1) {
            throw new StoreException('out_of_stock', ['product' => (string) $product->localized('name')]);
        }

        $item ??= new CartItem(['cart_id' => $cart->id, 'product_id' => $product->id, 'product_variant_id' => $variant?->id]);
        $item->quantity = $allowed;
        $item->save();
        $cart->touch();

        return $item;
    }

    /** Sets a line's quantity (0 removes it), up to what is left. */
    public function update(Cart $cart, CartItem $item, int $quantity): void
    {
        abort_unless($item->cart_id === $cart->id, 404);
        if ($quantity < 1) {
            $item->delete();

            return;
        }
        $item->update(['quantity' => max(1, $this->allowed($item->product, $item->variant, min(self::MAX_QUANTITY, $quantity)))]);
        $cart->touch();
    }

    public function remove(Cart $cart, CartItem $item): void
    {
        abort_unless($item->cart_id === $cart->id, 404);
        $item->delete();
    }

    /**
     * Puts an order's items back in the cart (its payment could not start), with its coupon;
     * anything no longer available is left out, and the cart page says so.
     */
    public function restore(Cart $cart, Order $order): void
    {
        foreach ($order->items as $item) {
            if ($item->product === null) {
                continue;
            }
            try {
                $this->add($cart, $item->product, $item->variant, (int) $item->quantity);
            } catch (StoreException) {
                // Sold out or off sale since: not put back.
            }
        }
        if (filled($order->coupon_code)) {
            $cart->update(['coupon_code' => $order->coupon_code]);
        }
    }

    public function clear(Cart $cart): void
    {
        $cart->items()->delete();
        $cart->update(['coupon_code' => null]);
    }

    /**
     * The cart's lines with today's prices and what stops each being ordered.
     *
     * @return Collection<int, CartLine>
     */
    public function lines(?Cart $cart): Collection
    {
        if ($cart === null) {
            return collect();
        }

        return $cart->items()->with(['product.images', 'product.variants', 'variant'])->get()
            ->filter(fn (CartItem $item) => $item->product !== null)
            ->map(function (CartItem $item): CartLine {
                $product = $item->product;
                $variant = $item->variant;
                $price = $variant ? $variant->effectivePrice() : (float) $product->price;
                $available = $product->available($variant);
                $problem = match (true) {
                    ! $product->isVisible() || ($variant !== null && ! $variant->is_active) || ($variant === null && $product->hasVariants()) => 'unavailable',
                    $available !== null && $available < 1 => 'out_of_stock',
                    $available !== null && $available < $item->quantity => 'limited',
                    $product->max_per_order !== null && $item->quantity > $product->max_per_order => 'limited',
                    default => null,
                };

                return new CartLine($item, $product, $variant, $price, $item->quantity, $problem, $available === null ? $product->max_per_order : min($available, $product->max_per_order ?? PHP_INT_MAX));
            })->values();
    }

    /** How many items the cart holds, for the header. */
    public function count(?Cart $cart): int
    {
        return $cart ? (int) $cart->items()->sum('quantity') : 0;
    }

    /**
     * @throws StoreException
     */
    private function assertBuyable(Product $product, ?ProductVariant $variant): void
    {
        if (! $product->isVisible() || ($variant !== null && ($variant->product_id !== $product->id || ! $variant->is_active))) {
            throw new StoreException('unavailable', ['product' => (string) $product->localized('name')]);
        }
        if ($variant === null && $product->hasVariants()) {
            throw new StoreException('choose_option');
        }
    }

    /** The quantity that can be kept: what was asked, capped by stock and the per-order limit. */
    private function allowed(Product $product, ?ProductVariant $variant, int $wanted): int
    {
        $available = $product->available($variant);
        $limit = min($wanted, $available ?? PHP_INT_MAX, $product->max_per_order ?? PHP_INT_MAX);

        return max(0, $limit);
    }

    /** The visitor's cart joined to the member's (or simply given to them). */
    private function merge(Cart $visitorCart, ?Cart $memberCart, User $user): Cart
    {
        if ($memberCart === null) {
            $visitorCart->update(['user_id' => $user->id]);

            return $visitorCart;
        }
        foreach ($visitorCart->items as $item) {
            $existing = $memberCart->items()->where('product_id', $item->product_id)->where('product_variant_id', $item->product_variant_id)->first();
            if ($existing) {
                $existing->update(['quantity' => max($existing->quantity, $item->quantity)]);
            } else {
                $item->update(['cart_id' => $memberCart->id]);
            }
        }
        if ($visitorCart->coupon_code && ! $memberCart->coupon_code) {
            $memberCart->update(['coupon_code' => $visitorCart->coupon_code]);
        }
        $visitorCart->delete();

        return $memberCart;
    }
}
