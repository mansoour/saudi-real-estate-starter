<?php

namespace App\Store\Checkout;

use App\Models\Cart;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\ShippingMethod;
use App\Models\User;
use App\Settings\SettingsService;
use App\Store\AddressBook;
use App\Store\Cart\CartLine;
use App\Store\Cart\CartService;
use App\Store\Coupons;
use App\Store\Inventory;
use App\Store\Orders\OrderHistory;
use App\Store\Orders\OrderManager;
use App\Store\Orders\OrderNotifier;
use App\Store\Orders\OrderPayments;
use App\Store\Orders\OrderWhatsApp;
use App\Store\Shipping\ShippingRates;
use App\Store\Store;
use App\Store\StoreException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns a cart into an order. Everything is checked again here, with today's prices and
 * stock: the items, the coupon, the shipping method for the address and the way to pay.
 * Stock is taken in the same transaction; then the payment starts as chosen:
 * - online: the order waits for the provider's confirmation (the customer goes to pay);
 * - transfer: it waits for the customer's receipt, then staff;
 * - cash on delivery: it is being prepared straight away, paid when collected;
 * - nothing to pay (a full discount): it is paid at once.
 * Unpaid orders lapse after the store's hold time and their stock goes back.
 */
class OrderPlacement
{
    public function __construct(
        private readonly Store $store,
        private readonly CartService $carts,
        private readonly Coupons $coupons,
        private readonly ShippingRates $rates,
        private readonly Totals $totals,
        private readonly Inventory $inventory,
        private readonly OrderHistory $history,
        private readonly OrderNotifier $notifier,
        private readonly OrderPayments $payments,
        private readonly SettingsService $settings,
    ) {}

    /**
     * @param  array{name: string, email: string, phone?: string|null, address?: array<string, string|null>|null, shipping_method_id?: int|null,
     *               payment_method: string, payment_account_id?: int|null, note?: string|null, whatsapp_updates?: bool|null, save_address?: bool|null}  $data
     *
     * @throws StoreException
     */
    public function place(Cart $cart, array $data, ?User $user): Order
    {
        if (! $this->store->enabled() || $this->store->catalogOnly()) {
            throw new StoreException('closed');
        }
        $lines = $this->carts->lines($cart);
        $this->assertLines($lines);

        $email = mb_strtolower(trim($data['email']));
        $coupon = $this->coupon($cart, $lines, $email, $user);
        $requiresShipping = $lines->contains(fn (CartLine $line) => $line->product->isPhysical());
        $address = $requiresShipping ? $this->address($data['address'] ?? []) : null;
        $method = $requiresShipping ? $this->method($data['shipping_method_id'] ?? null, $address, $lines) : null;

        $paymentMethod = (string) $data['payment_method'];
        $totals = $this->totals->calculate($lines, $coupon, $method, $paymentMethod === 'cod');
        if ($totals['total'] <= 0) {
            $paymentMethod = 'free';
        } else {
            $allowed = $this->store->paymentMethods($requiresShipping, (bool) ($method?->cod_allowed ?? false), $totals['total']);
            if (! in_array($paymentMethod, $allowed, true)) {
                throw new StoreException('payment_method');
            }
        }
        $minimum = (int) $this->settings->get('store.min_order');
        if ($minimum > 0 && $totals['subtotal'] < $minimum) {
            throw new StoreException('minimum', ['amount' => $this->store->money($minimum)]);
        }
        $account = null;
        if ($paymentMethod === 'transfer') {
            $account = PaymentAccount::query()->where('is_active', true)->find($data['payment_account_id'] ?? 0)
                ?? PaymentAccount::query()->where('is_active', true)->orderBy('sort_order')->first();
            if ($account === null) {
                throw new StoreException('payment_method');
            }
        }

        $order = DB::transaction(function () use ($cart, $lines, $data, $user, $email, $coupon, $address, $method, $paymentMethod, $totals): Order {
            if ($coupon !== null) {
                $this->claimCoupon($coupon, $lines, $email, $user);
            }
            $order = Order::query()->create([
                'user_id' => $user?->id,
                'locale' => app()->getLocale(),
                'status' => $paymentMethod === 'cod' ? Order::PROCESSING : Order::PENDING,
                'payment_status' => $paymentMethod === 'cod' ? 'cod' : 'unpaid',
                'payment_method' => $paymentMethod,
                'customer_name' => trim($data['name']),
                'customer_email' => $email,
                'customer_phone' => $data['phone'] ?? null,
                'whatsapp_updates' => filled($data['phone'] ?? null) && (bool) ($data['whatsapp_updates'] ?? false),
                'shipping_address' => $address,
                'shipping_method_id' => $method?->id,
                'shipping_method_name' => $method?->name,
                'subtotal' => $totals['subtotal'],
                'discount_amount' => $totals['discount'],
                'coupon_id' => $coupon?->id,
                'coupon_code' => $coupon?->code,
                'shipping_amount' => $totals['shipping'],
                'cod_fee' => $totals['cod_fee'],
                'tax_percent' => $totals['tax_percent'],
                'prices_include_tax' => $totals['prices_include_tax'],
                'tax_amount' => $totals['tax'],
                'total' => $totals['total'],
                'currency' => $this->store->currency(),
                'requires_shipping' => $totals['requires_shipping'],
                'has_digital' => $totals['has_digital'],
                'customer_note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
                'expires_at' => match ($paymentMethod) {
                    'online', 'tabby', 'tamara' => now()->addHours((int) $this->settings->get('store.hold_hours')),
                    'transfer' => now()->addDays(max(1, (int) $this->settings->get('payments.transfer_days'))),
                    default => null,
                },
            ]);

            foreach ($lines as $line) {
                $product = $line->product;
                $order->items()->create([
                    'product_id' => $product->id,
                    'product_variant_id' => $line->variant?->id,
                    'type' => $product->type,
                    'name' => $product->name,
                    'variant_name' => $line->variant?->names() ?: null,
                    'sku' => $line->variant?->sku ?? $product->sku,
                    'unit_price' => $line->unitPrice,
                    'quantity' => $line->quantity,
                    'discount_amount' => $totals['line_discounts'][$line->item->id] ?? 0,
                    'total' => round($line->total() - ($totals['line_discounts'][$line->item->id] ?? 0), 2),
                    'is_taxable' => $product->is_taxable,
                    'weight_grams' => $line->variant?->weight_grams ?? $product->weight_grams,
                    'delivery_mode' => $product->isDigital() ? $product->delivery_mode : null,
                    // A fixed text is kept as it is today, in every language.
                    'delivery_content' => $product->isDigital() && $product->delivery_mode === 'text' ? json_encode($product->delivery_text, JSON_UNESCAPED_UNICODE) : null,
                ]);
            }

            $this->inventory->reserve($order->load('items'));
            $this->history->record($order, 'placed', ['method' => $paymentMethod, 'total' => (string) $order->total], $user);
            $this->carts->clear($cart);

            return $order;
        });

        if ($paymentMethod === 'transfer') {
            $this->payments->transfer($order, $account);
        }
        // The address kept in the member's address book for next time, when they left the box ticked.
        if ($user !== null && $address !== null && (bool) ($data['save_address'] ?? false)) {
            app(AddressBook::class)->remember($user, $address);
        }
        // Instalments: the customer goes straight to Tabby's or Tamara's page; they hear from us once it is paid.
        if (! in_array($paymentMethod, Payment::INSTALMENTS, true)) {
            $this->notifier->customer($order, 'order_placed', ['method' => __('store.payment_methods.'.$paymentMethod, [], $order->locale)]);
        }
        if ($paymentMethod === 'cod') {
            $this->notifier->staff('staff_new_order', $order);
            app(OrderWhatsApp::class)->askToConfirm($order);
        }
        if ($paymentMethod === 'free') {
            app(OrderManager::class)->markPaid($order);
        }

        return $order->refresh();
    }

    /**
     * @param  Collection<int, CartLine>  $lines
     *
     * @throws StoreException
     */
    private function assertLines(Collection $lines): void
    {
        if ($lines->isEmpty()) {
            throw new StoreException('empty');
        }
        $problem = $lines->first(fn (CartLine $line) => $line->problem !== null);
        if ($problem) {
            throw new StoreException($problem->problem === 'limited' ? 'only_left' : $problem->problem, ['product' => $problem->name(), 'count' => (int) $problem->available]);
        }
    }

    /** @param  Collection<int, CartLine>  $lines */
    private function coupon(Cart $cart, Collection $lines, string $email, ?User $user): ?Coupon
    {
        if (blank($cart->coupon_code)) {
            return null;
        }
        $coupon = $this->coupons->find($cart->coupon_code);
        if ($coupon === null) {
            throw new StoreException('coupon_unknown');
        }
        $problem = $this->coupons->problem($coupon, $lines, $email, $user?->id);
        if ($problem !== null) {
            throw new StoreException('coupon_'.$problem);
        }

        return $coupon;
    }

    /**
     * Checks the coupon again with its row locked, so checkouts using it wait for each other
     * and two at once can't both take its last use. Call first inside the order's transaction
     * (the uses are counted after the lock, from orders already placed).
     *
     * @param  Collection<int, CartLine>  $lines
     *
     * @throws StoreException when it can no longer be used
     */
    private function claimCoupon(Coupon $coupon, Collection $lines, string $email, ?User $user): void
    {
        $locked = Coupon::query()->lockForUpdate()->find($coupon->id);
        $problem = $locked === null ? 'unknown' : $this->coupons->problem($locked, $lines, $email, $user?->id);
        if ($problem !== null) {
            throw new StoreException('coupon_'.$problem);
        }
    }

    /**
     * @param  array<string, string|null>  $address
     * @return array<string, string|null>
     */
    private function address(array $address): array
    {
        $clean = collect(['name', 'phone', 'country', 'city', 'district', 'street', 'building', 'postal_code', 'notes'])
            ->mapWithKeys(fn (string $key) => [$key => filled($address[$key] ?? null) ? trim((string) $address[$key]) : null])->all();
        $clean['country'] = strtoupper((string) ($clean['country'] ?? ''));

        return $clean;
    }

    /**
     * @param  array<string, string|null>|null  $address
     * @param  Collection<int, CartLine>  $lines
     *
     * @throws StoreException when the method isn't offered for the address
     */
    private function method(mixed $id, ?array $address, Collection $lines): ShippingMethod
    {
        $weight = (int) $lines->filter(fn (CartLine $line) => $line->product->isPhysical())->sum(fn (CartLine $line) => $line->weight());
        $subtotal = (float) $lines->sum(fn (CartLine $line) => $line->total());
        $offered = $this->rates->methodsFor((string) ($address['country'] ?? ''), $address['city'] ?? null, $weight, $subtotal);
        $match = $offered->first(fn (array $option) => $option['method']->id === (int) $id);
        if ($match === null) {
            throw new StoreException($offered->isEmpty() ? 'no_shipping' : 'shipping_method');
        }

        return $match['method'];
    }
}
