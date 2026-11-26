<?php

namespace App\Http\Controllers\Store;

use App\Billing\Payments\CheckoutException;
use App\Billing\Payments\InstalmentException;
use App\Billing\Payments\PaymentSync;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderRequest;
use App\Models\Payment;
use App\Settings\SettingsService;
use App\Store\Orders\DigitalDelivery;
use App\Store\Orders\OrderManager;
use App\Store\Orders\OrderPayments;
use App\Store\StoreException;
use App\Support\Tracking;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A customer's orders: the list in their account, and each order's page, open to its owner
 * or to anyone with the link from the order's emails (it carries the order's key). From there
 * they pay (again), send a transfer receipt, follow shipments, download what they bought, print
 * the invoice, and ask to cancel or return. Guests find an order by its number and email.
 */
class OrderController extends Controller
{
    public function index(Request $request): View
    {
        return view('store.orders.index', [
            'orders' => Order::query()->where('user_id', $request->user()->id)->with('items')->latest('id')->paginate(15),
        ]);
    }

    public function show(Request $request, Order $order, DigitalDelivery $digital): View
    {
        $this->authorizeOrder($request, $order);
        $order->load(['items.licenseKeys', 'items.downloads.file', 'items.product.images', 'shipments', 'payments.paymentAccount', 'requests', 'events' => fn ($q) => $q->where('is_public', true)]);
        $payment = $order->payments->first();
        $returnDays = (int) app(SettingsService::class)->get('store.return_days');
        $since = $order->delivered_at ?? $order->completed_at;
        // Just placed (or paid on the provider's page): a purchase for the marketing tags, once per order.
        if (in_array(session('order-status'), ['placed', 'paid'], true)) {
            app(Tracking::class)->purchase($request, $order);
        }

        return view('store.orders.show', [
            'order' => $order,
            'key' => $this->key($request, $order),
            'payment' => $payment,
            'digital' => $digital,
            'canCancel' => $order->cancellable() && (bool) app(SettingsService::class)->get('store.cancel_requests') && $order->requests->where('status', 'open')->isEmpty(),
            'canReturn' => $returnDays > 0 && $since !== null && $since->copy()->addDays($returnDays)->isFuture() && in_array($order->status, [Order::DELIVERED, Order::COMPLETED], true)
                && $order->requests->where('status', 'open')->isEmpty() && $order->items->contains(fn ($item) => $item->isPhysical()),
        ]);
    }

    /** Back from the payment page: the payment is checked straight away, then the order shows. */
    public function paid(Request $request, Order $order, PaymentSync $sync): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        // The latest try (card online, Tabby or Tamara): a customer may have tried more than once.
        $payment = $order->payments()->whereIn('provider', [...Payment::ONLINE, ...Payment::INSTALMENTS])->latest('id')->first();
        if ($payment && $payment->isPending()) {
            $sync->refresh($payment);
        }

        return redirect()->to($this->link($request, $order))->with('order-status', $order->refresh()->isPaid() ? 'paid' : 'payment-waiting');
    }

    /** Pay an unpaid order online or in instalments (again): to the provider's page. */
    public function pay(Request $request, Order $order, OrderPayments $payments): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        abort_unless($order->awaitsPayment() && $order->paysOnProviderPage(), 404);

        try {
            return redirect()->away((string) $payments->start($order)->payment_link);
        } catch (CheckoutException|InstalmentException) {
            return redirect()->to($this->link($request, $order))->with('order-status', 'payment-failed');
        }
    }

    public function receipt(Request $request, Order $order, OrderPayments $payments): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $file = $request->validate(['receipt' => ['required', 'file', 'mimes:png,jpg,jpeg,webp,pdf', 'max:5120']])['receipt'];
        $payment = $order->payments()->where('provider', Payment::TRANSFER)->whereIn('status', [Payment::PENDING, Payment::REVIEW])->firstOrFail();
        $payments->receipt($order, $payment, $file);

        return redirect()->to($this->link($request, $order))->with('order-status', 'receipt-received');
    }

    /** Asks to cancel, or to return items (order item id => quantity). */
    public function request(Request $request, Order $order, OrderManager $orders): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $data = $request->validate([
            'type' => ['required', Rule::in(OrderRequest::TYPES)],
            'reason' => ['required', Rule::in(OrderRequest::REASONS)],
            'details' => ['nullable', 'string', 'max:1000'],
            'items' => ['array'],
            'items.*' => ['integer', 'min:0', 'max:99'],
        ]);

        try {
            $made = $orders->request($order, $data['type'], $data['reason'], $data['details'] ?? null, $data['items'] ?? []);
        } catch (StoreException $exception) {
            return redirect()->to($this->link($request, $order))->withErrors(['request' => $exception->text()]);
        }

        return redirect()->to($this->link($request, $order))->with('order-status', $made === null ? 'cancelled' : 'request-sent');
    }

    /** The order's invoice, to print or save as PDF (once paid). */
    public function invoice(Request $request, Order $order): View
    {
        $this->authorizeOrder($request, $order);
        abort_unless($order->isPaid() || $order->payment_status === 'refunded', 404);

        return view('store.invoice', ['order' => $order->load('items'), 'slip' => false]);
    }

    public function trackForm(): View
    {
        return view('store.orders.track');
    }

    public function track(Request $request): RedirectResponse
    {
        $data = $request->validate(['number' => ['required', 'string', 'max:20'], 'email' => ['required', 'email', 'max:255']]);
        $order = Order::query()->where('number', ltrim(trim($data['number']), '#'))->where('customer_email', mb_strtolower(trim($data['email'])))->first();
        if ($order === null) {
            return back()->withInput()->withErrors(['number' => __('store.orders.track_not_found')]);
        }

        return redirect()->to($order->customerUrl());
    }

    /** The owner signed in, or the order's key in the link (remembered for this visit); anyone else: not found. */
    private function authorizeOrder(Request $request, Order $order): void
    {
        $owner = $order->user_id !== null && $request->user()?->id === $order->user_id;
        $key = (string) $request->query('key', '');
        $remembered = in_array($order->id, (array) $request->session()->get('store.orders', []), true);
        $byKey = $key !== '' && hash_equals($order->access_token, $key);
        abort_unless($owner || $byKey || $remembered, 404);
        if ($byKey && ! $remembered) {
            $request->session()->push('store.orders', $order->id);
        }
    }

    private function key(Request $request, Order $order): ?string
    {
        return $request->user()?->id === $order->user_id && $order->user_id !== null ? null : $order->access_token;
    }

    private function link(Request $request, Order $order): string
    {
        return $this->key($request, $order) === null ? route('orders.show', $order) : $order->customerUrl();
    }
}
