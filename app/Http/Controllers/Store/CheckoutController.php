<?php

namespace App\Http\Controllers\Store;

use App\Billing\Payments\CheckoutException;
use App\Billing\Payments\InstalmentException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Store\PlaceOrderRequest;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\ShippingMethod;
use App\Store\AddressBook;
use App\Store\Cart\CartLine;
use App\Store\Cart\CartService;
use App\Store\Checkout\OrderPlacement;
use App\Store\Checkout\Totals;
use App\Store\Coupons;
use App\Store\Orders\OrderManager;
use App\Store\Orders\OrderPayments;
use App\Store\Orders\OrderWhatsApp;
use App\Store\Shipping\ShippingRates;
use App\Store\Store;
use App\Store\StoreException;
use App\Support\Countries;
use App\Support\Tracking;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Checkout: contact details, the address (only for orders with something to ship), the
 * shipping method and the way to pay, with the totals worked out again as they change. Guests
 * may check out when the store allows it; members' details are filled in.
 */
class CheckoutController extends Controller
{
    public function __construct(
        private readonly CartService $carts,
        private readonly Store $store,
        private readonly Totals $totals,
        private readonly Coupons $coupons,
        private readonly ShippingRates $rates,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        abort_if($this->store->catalogOnly(), 404);
        $cart = $this->carts->current($request);
        $lines = $this->carts->lines($cart);
        if ($lines->isEmpty()) {
            return redirect()->route('cart.show');
        }
        if ($request->user() === null && ! $this->store->get('guest_checkout')) {
            return redirect()->guest(route('login'));
        }
        app(Tracking::class)->beginCheckout($lines);
        $user = $request->user();
        $last = $user ? Order::query()->where('user_id', $user->id)->whereNotNull('shipping_address')->latest('id')->first() : null;
        $countries = $this->rates->countries();
        // Saved addresses the store ships to; the default (or newest) is filled in first.
        $saved = $user ? app(AddressBook::class)->for($user)->filter(fn ($address) => in_array($address->country, $countries, true))->values() : collect();

        return view('store.checkout', [
            'lines' => $lines,
            'ships' => $lines->contains(fn (CartLine $line) => $line->product->isPhysical()),
            'quote' => $this->quoteFor($request, $lines, []),
            'countries' => collect($countries)->mapWithKeys(fn (string $code) => [$code => Countries::name($code)])->sort()->all(),
            'defaults' => [
                'name' => $user?->name,
                'email' => $user?->email,
                'phone' => $last?->customer_phone ?? $saved->first()?->phone,
                'address' => $saved->first()?->toShipping() ?? $last?->shipping_address ?? ['country' => in_array($this->store->get('default_country'), $countries, true) ? $this->store->get('default_country') : ($countries[0] ?? null)],
            ],
            'savedAddresses' => $saved,
            'accounts' => PaymentAccount::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'note' => $this->store->get('checkout_note'),
            'whatsapp' => app(OrderWhatsApp::class)->offered(),
        ]);
    }

    /** The shipping methods and totals for the address and choices so far (the page asks as they change). */
    public function quote(Request $request): JsonResponse
    {
        $lines = $this->carts->lines($this->carts->current($request));

        return response()->json(['data' => $this->quoteFor($request, $lines, $request->validate([
            'country' => ['nullable', 'string', 'size:2'],
            'city' => ['nullable', 'string', 'max:80'],
            'shipping_method_id' => ['nullable', 'integer'],
            'payment_method' => ['nullable', 'string', 'max:16'],
            'email' => ['nullable', 'string', 'max:255'],
        ]))]);
    }

    public function place(PlaceOrderRequest $request, OrderPlacement $placement, OrderPayments $payments, OrderManager $manager): RedirectResponse
    {
        $cart = $this->carts->current($request);
        if ($cart === null) {
            return redirect()->route('cart.show');
        }
        if ($request->user() === null && ! $this->store->get('guest_checkout')) {
            return redirect()->guest(route('login'));
        }

        try {
            $order = $placement->place($cart, $request->validated(), $request->user());
        } catch (StoreException $exception) {
            return back()->withInput()->withErrors(['checkout' => $exception->text()]);
        }

        if (in_array($order->payment_method, Payment::INSTALMENTS, true)) {
            try {
                return redirect()->away((string) $payments->start($order)->payment_link);
            } catch (InstalmentException) {
                // Turned down (or unreachable): the order is withdrawn and the cart filled again, to choose another way to pay.
                $provider = __('store.payment_methods.'.$order->payment_method);
                $manager->withdraw($order, __('store.orders.declined_reason', ['provider' => $provider], $order->locale));
                $this->carts->restore($this->carts->current($request, create: true), $order->load('items.product', 'items.variant'));

                return redirect()->route('store.checkout')->withInput()->withErrors(['checkout' => __('store.errors.instalments_declined', ['provider' => $provider])]);
            }
        }
        if ($order->payment_method === 'online') {
            try {
                return redirect()->away((string) $payments->online($order)->payment_link);
            } catch (CheckoutException $exception) {
                return redirect()->to($order->customerUrl())->with('order-status', 'payment-failed');
            }
        }

        return redirect()->to($order->customerUrl())->with('order-status', 'placed');
    }

    /**
     * @param  Collection<int, CartLine>  $lines
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function quoteFor(Request $request, Collection $lines, array $input): array
    {
        $cart = $this->carts->current($request);
        $coupon = $cart?->coupon_code ? $this->coupons->find($cart->coupon_code) : null;
        if ($coupon && $this->coupons->problem($coupon, $lines, $input['email'] ?? $request->user()?->email, $request->user()?->id) !== null) {
            $coupon = null;
        }
        $ships = $lines->contains(fn (CartLine $line) => $line->product->isPhysical());
        $weight = (int) $lines->sum(fn (CartLine $line) => $line->product->isPhysical() ? $line->weight() : 0);
        $subtotal = (float) $lines->sum(fn (CartLine $line) => $line->total());
        $country = strtoupper((string) ($input['country'] ?? ''));
        $options = $ships && $country !== '' ? $this->rates->methodsFor($country, $input['city'] ?? null, $weight, $subtotal) : collect();
        /** @var ShippingMethod|null $method */
        $method = $options->first(fn (array $option) => $option['method']->id === (int) ($input['shipping_method_id'] ?? 0))['method'] ?? $options->first()['method'] ?? null;
        $cod = ($input['payment_method'] ?? null) === 'cod';
        $totals = $this->totals->calculate($lines, $coupon, $method, $cod && (bool) $method?->cod_allowed);
        $methods = $totals['total'] <= 0 ? ['free'] : $this->store->paymentMethods($ships, (bool) ($method?->cod_allowed ?? false), $totals['total']);

        return [
            'ships' => $ships,
            'shipping' => $options->map(fn (array $option) => [
                'id' => $option['method']->id,
                'name' => $option['method']->localized('name'),
                'description' => $option['method']->localized('description'),
                'days' => $option['method']->min_days !== null || $option['method']->max_days !== null
                    ? __('store.checkout.days', ['min' => $option['method']->min_days ?? $option['method']->max_days, 'max' => $option['method']->max_days ?? $option['method']->min_days]) : null,
                'cost' => $option['cost'],
                'cost_label' => $option['cost'] > 0 && ! $totals['free_shipping'] ? $this->store->money($option['cost']) : __('store.checkout.free'),
                'cod' => (bool) $option['method']->cod_allowed,
                'cod_fee' => (float) $option['method']->cod_fee > 0 ? $this->store->money($option['method']->cod_fee) : null,
                'pickup' => (bool) $option['method']->is_pickup,
            ])->values(),
            'shipping_method_id' => $method?->id,
            'no_shipping' => $ships && $country !== '' && $options->isEmpty(),
            'payment_methods' => $methods,
            'coupon' => $coupon?->code,
            'totals' => [
                'subtotal' => $this->store->money($totals['subtotal']),
                'discount' => $totals['discount'] > 0 ? '−'.$this->store->money($totals['discount']) : null,
                'shipping' => $ships ? ($method ? ($totals['shipping'] > 0 ? $this->store->money($totals['shipping']) : __('store.checkout.free')) : '—') : null,
                'cod_fee' => $totals['cod_fee'] > 0 ? $this->store->money($totals['cod_fee']) : null,
                'tax' => $totals['tax'] > 0 ? $this->store->money($totals['tax']) : null,
                'tax_label' => $totals['prices_include_tax'] ? __('store.totals.tax_included', ['percent' => $totals['tax_percent']]) : __('store.totals.tax', ['percent' => $totals['tax_percent']]),
                'total' => $this->store->money($totals['total']),
            ],
        ];
    }
}
