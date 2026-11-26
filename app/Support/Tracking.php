<?php

namespace App\Support;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Settings\SettingsService;
use Illuminate\Http\Request;

/**
 * Marketing tags (Settings → Tracking): Google Analytics 4 and the Meta, TikTok and Snap pixels,
 * each on once its id is entered. They load only for visitors who chose "Accept all" in the
 * cookie notice (the cookie_notice cookie set to "all"); nothing is sent before.
 *
 * The shop's events are collected here as they happen (a product viewed, added to the cart,
 * checkout started, an order placed) and written into the page by <x-tracking />, which sends
 * each to every tag in its own words. An event that happens before a redirect (adding to the
 * cart) waits in the session for the next page. A purchase is sent once per order.
 */
class Tracking
{
    /** The tags and the setting holding each one's id. */
    public const TAGS = ['ga4' => 'tracking.ga4_id', 'meta' => 'tracking.meta_pixel_id', 'tiktok' => 'tracking.tiktok_pixel_id', 'snap' => 'tracking.snap_pixel_id'];

    /** The cookie notice's answer that allows the tags. */
    public const CONSENT = 'all';

    private const SESSION = 'tracking.events';

    private const TRACKED_ORDERS = 'tracking.orders';

    public function __construct(private readonly SettingsService $settings) {}

    /** @return array<string, string> tag => its id, for the tags set up */
    public function ids(): array
    {
        return array_filter(array_map(fn (string $key) => trim((string) $this->settings->get($key)), self::TAGS));
    }

    /** At least one tag is set up: the cookie notice asks before any loads. */
    public function active(): bool
    {
        return $this->ids() !== [];
    }

    public function consented(Request $request): bool
    {
        return $request->cookie('cookie_notice') === self::CONSENT;
    }

    /** A product page seen. */
    public function viewItem(Product $product): void
    {
        $this->push('view_item', $this->products([[$product, null, 1, (float) $product->price]]));
    }

    /** Added to the cart (sent on the page that follows). */
    public function addToCart(Product $product, ?ProductVariant $variant, int $quantity): void
    {
        $price = $variant ? $variant->effectivePrice() : (float) $product->price;
        $this->later('add_to_cart', $this->products([[$product, $variant, $quantity, $price]]));
    }

    /**
     * Checkout opened with these lines.
     *
     * @param  iterable<object{product: Product, variant: ?ProductVariant, quantity: int, unitPrice: float}>  $lines
     */
    public function beginCheckout(iterable $lines): void
    {
        $rows = [];
        foreach ($lines as $line) {
            $rows[] = [$line->product, $line->variant, $line->quantity, $line->unitPrice];
        }
        $this->push('begin_checkout', $this->products($rows));
    }

    /** An order placed (or paid, when paid online), once per order in this browser. */
    public function purchase(Request $request, Order $order): void
    {
        $tracked = (array) $request->session()->get(self::TRACKED_ORDERS, []);
        if (! $this->active() || in_array($order->id, $tracked, true)) {
            return;
        }
        $request->session()->put(self::TRACKED_ORDERS, array_slice([...$tracked, $order->id], -20));
        $this->push('purchase', [
            'transaction_id' => (string) $order->number,
            'currency' => $order->currency,
            'value' => round((float) $order->total, 2),
            'tax' => round((float) $order->tax_amount, 2),
            'shipping' => round((float) $order->shipping_amount, 2),
            'items' => $order->items->map(fn (OrderItem $item) => [
                'id' => (string) ($item->sku ?: $item->product_id),
                'name' => $item->displayName(),
                'price' => round((float) $item->unit_price, 2),
                'quantity' => (int) $item->quantity,
            ])->values()->all(),
        ]);
    }

    /**
     * The events for this page: those that waited for it and those of this request.
     *
     * @return list<array{name: string, data: array<string, mixed>}>
     */
    public function events(Request $request): array
    {
        $waiting = $request->hasSession() ? (array) $request->session()->pull(self::SESSION, []) : [];

        return [...$waiting, ...(array) $request->attributes->get(self::SESSION, [])];
    }

    /** @param  array<string, mixed>  $data */
    private function push(string $name, array $data): void
    {
        // Kept on the request itself, so nothing carries over to another request (long-running servers, tests).
        if ($this->active()) {
            $request = request();
            $request->attributes->set(self::SESSION, [...(array) $request->attributes->get(self::SESSION, []), ['name' => $name, 'data' => $data]]);
        }
    }

    /** @param  array<string, mixed>  $data */
    private function later(string $name, array $data): void
    {
        $request = request();
        if ($this->active() && $request->hasSession()) {
            $request->session()->put(self::SESSION, [...(array) $request->session()->get(self::SESSION, []), ['name' => $name, 'data' => $data]]);
        }
    }

    /**
     * @param  list<array{0: Product, 1: ?ProductVariant, 2: int, 3: float}>  $rows
     * @return array{currency: string, value: float, items: list<array{id: string, name: string, price: float, quantity: int}>}
     */
    private function products(array $rows): array
    {
        $items = array_map(fn (array $row) => [
            'id' => (string) ($row[1]?->sku ?: $row[0]->sku ?: $row[0]->id),
            'name' => trim((string) $row[0]->localized('name').($row[1] ? ' '.$row[1]->name() : '')),
            'price' => round($row[3], 2),
            'quantity' => $row[2],
        ], $rows);

        return [
            'currency' => (string) config('saas.currency', 'SAR'),
            'value' => round(array_sum(array_map(fn (array $item) => $item['price'] * $item['quantity'], $items)), 2),
            'items' => $items,
        ];
    }
}
