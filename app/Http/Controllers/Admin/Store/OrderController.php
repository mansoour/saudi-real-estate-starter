<?php

namespace App\Http\Controllers\Admin\Store;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Shipment;
use App\Models\StoreCarrier;
use App\Store\Orders\DigitalDelivery;
use App\Store\Orders\OrderHistory;
use App\Store\Orders\OrderManager;
use App\Store\Orders\OrderNotifier;
use App\Store\Orders\OrderWhatsApp;
use App\Store\StoreException;
use App\Support\CsvCell;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Orders for staff: the list (by status, payment, search, dates), and each order with
 * everything to do on it: mark paid (cash collected), ship in parcels with tracking, update a
 * parcel, deliver digital items by hand, send the order email again, complete, cancel, refund,
 * notes and messages to the customer, the invoice and the packing slip.
 */
class OrderController extends Controller
{
    public const TABS = ['all', 'to_fulfil', 'unpaid', 'cod', 'unconfirmed', 'shipped', 'completed', 'cancelled'];

    public function __construct(private readonly OrderManager $orders) {}

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'all';
        $orders = $this->filtered($request, $tab)->with('items')->latest('id')->paginate(30)->withQueryString();

        return view('admin.store.orders.index', [
            'orders' => $orders,
            'tab' => $tab,
            'search' => trim((string) $request->query('q', '')),
            'counts' => [
                'to_fulfil' => Order::query()->toFulfil()->count(),
                'unpaid' => Order::query()->where('status', Order::PENDING)->count(),
                'cod' => Order::query()->where('payment_status', 'cod')->whereNotIn('status', [Order::CANCELLED])->count(),
                'unconfirmed' => Order::query()->where('payment_status', 'cod')->where('status', Order::PROCESSING)->whereIn('cod_confirmation', ['sent', 'failed'])->count(),
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'all';
        $orders = $this->filtered($request, $tab)->with('items')->latest('id')->limit(5000)->get();

        return response()->streamDownload(function () use ($orders): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn (string $column) => __('store.admin.orders.export.'.$column), ['number', 'date', 'customer', 'email', 'phone', 'status', 'payment', 'method', 'items', 'subtotal', 'discount', 'shipping', 'tax', 'total', 'refunded', 'city']));
            foreach ($orders as $order) {
                fputcsv($out, array_map(fn ($value) => CsvCell::safe((string) $value), [
                    $order->number, $order->created_at->timezone(config('saas.business_timezone'))->format('Y-m-d H:i'), $order->customer_name, $order->customer_email, $order->customer_phone,
                    __('store.statuses.'.$order->status), __('store.payment_statuses.'.$order->payment_status), __('store.payment_methods.'.$order->payment_method),
                    $order->items->sum('quantity'), $order->subtotal, $order->discount_amount, $order->shipping_amount, $order->tax_amount, $order->total, $order->refunded_amount,
                    $order->shipping_address['city'] ?? '',
                ]));
            }
            fclose($out);
        }, 'orders-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function show(Order $order, DigitalDelivery $digital): View
    {
        $order->load(['items.product.images', 'items.licenseKeys', 'items.downloads.file', 'shipments.carrier', 'payments.paymentAccount', 'events.actor:id,name', 'requests.decidedBy:id,name', 'user', 'coupon']);

        return view('admin.store.orders.show', [
            'order' => $order,
            'carriers' => StoreCarrier::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'digital' => $digital,
            'otherOrders' => Order::query()->whereKeyNot($order->id)->where('customer_email', $order->customer_email)->latest('id')->limit(5)->get(),
        ]);
    }

    public function invoice(Order $order): View
    {
        return view('store.invoice', ['order' => $order->load('items'), 'slip' => false]);
    }

    public function packingSlip(Order $order): View
    {
        return view('store.invoice', ['order' => $order->load('items'), 'slip' => true]);
    }

    /** Cash collected (or money received another way): the order is paid. */
    public function markPaid(Request $request, Order $order): RedirectResponse
    {
        abort_if($order->isPaid() || in_array($order->payment_status, ['refunded'], true), 404);
        $this->orders->markPaid($order, null, $request->user());

        return back()->with('status', 'paid');
    }

    /** Staff confirmed a cash on delivery order with the customer themselves (it was not answered on WhatsApp). */
    public function confirmCod(Request $request, Order $order, OrderWhatsApp $whatsapp): RedirectResponse
    {
        abort_unless($order->payment_status === 'cod' && $order->status !== Order::CANCELLED, 404);
        $whatsapp->confirmByStaff($order, $request->user());

        return back()->with('status', 'cod-confirmed');
    }

    public function ship(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array'],
            'items.*' => ['integer', 'min:0', 'max:999'],
            'carrier_id' => ['nullable', 'integer', Rule::exists('store_carriers', 'id')],
            'carrier_name' => ['nullable', 'string', 'max:80'],
            'tracking_number' => ['nullable', 'string', 'max:80'],
            'note' => ['nullable', 'string', 'max:500'],
            'notify' => ['boolean'],
        ]);
        try {
            $this->orders->ship($order, array_map('intval', $data['items']), isset($data['carrier_id']) ? StoreCarrier::query()->find($data['carrier_id']) : null,
                $data['carrier_name'] ?? null, $data['tracking_number'] ?? null, $data['note'] ?? null, $request->user(), $request->boolean('notify', true));
        } catch (StoreException $exception) {
            return back()->withErrors(['ship' => $exception->text()]);
        }

        return back()->with('status', 'shipped');
    }

    public function updateShipment(Request $request, Order $order, Shipment $shipment): RedirectResponse
    {
        abort_unless($shipment->order_id === $order->id, 404);
        $data = $request->validate(['status' => ['required', Rule::in(Shipment::STATUSES)], 'collected' => ['boolean']]);
        $this->orders->updateShipment($shipment, $data['status'], $request->user(), $request->boolean('collected'));

        return back()->with('status', 'shipment-updated');
    }

    /** A digital item delivered by hand: what staff write goes to the customer. */
    public function deliver(Request $request, Order $order, OrderItem $item, DigitalDelivery $digital): RedirectResponse
    {
        abort_unless($item->order_id === $order->id && $item->isDigital() && $order->isPaid(), 404);
        $content = (string) $request->validate(['content' => ['required', 'string', 'max:5000']])['content'];
        $digital->deliverManually($item, $content, $request->user());

        return back()->with('status', 'delivered');
    }

    public function resetDownloads(Order $order, OrderItem $item, DigitalDelivery $digital, OrderHistory $history): RedirectResponse
    {
        abort_unless($item->order_id === $order->id && $item->isDigital(), 404);
        $digital->resetDownloads($item);
        $history->record($order, 'downloads_reset', ['item' => $item->displayName()], request()->user());

        return back()->with('status', 'downloads-reset');
    }

    /** Sends the latest order email again (the delivery for digital orders, else the confirmation). */
    public function resend(Order $order, OrderNotifier $notifier, OrderHistory $history): RedirectResponse
    {
        $type = $order->items()->whereNotNull('delivered_at')->where('type', 'digital')->exists() ? 'order_digital' : ($order->isPaid() ? 'order_paid' : 'order_placed');
        $notifier->customer($order, $type, ['method' => __('store.payment_methods.'.$order->payment_method, [], $order->locale)]);
        $history->record($order, 'email_resent', ['type' => $type], request()->user(), public: false);

        return back()->with('status', 'resent');
    }

    public function complete(Request $request, Order $order): RedirectResponse
    {
        try {
            $this->orders->complete($order, $request->user());
        } catch (StoreException $exception) {
            return back()->withErrors(['order' => $exception->text()]);
        }

        return back()->with('status', 'completed');
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500'], 'send_back' => ['boolean']]);
        if ($order->isPaid() && ! $request->user()->can('store.refunds')) {
            abort(403);
        }
        try {
            $this->orders->cancel($order, $data['reason'] ?? null, $request->user(), $request->boolean('send_back'));
        } catch (StoreException $exception) {
            return back()->withErrors(['order' => $exception->text()]);
        }

        return back()->with('status', 'cancelled');
    }

    public function refund(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'items' => ['array'],
            'items.*' => ['integer', 'min:0', 'max:999'],
            'note' => ['required', 'string', 'max:1000'],
            'restock' => ['boolean'],
            'send_back' => ['boolean'],
        ]);
        try {
            $this->orders->refund($order, (float) $data['amount'], array_map('intval', $data['items'] ?? []), $data['note'], $request->user(), $request->boolean('send_back'), $request->boolean('restock'));
        } catch (StoreException $exception) {
            return back()->withInput()->withErrors(['refund' => $exception->text()]);
        }

        return back()->with('status', 'refunded');
    }

    public function note(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'max:2000'], 'to_customer' => ['boolean']]);
        $this->orders->note($order, $data['text'], $request->user(), $request->boolean('to_customer'));

        return back()->with('status', $request->boolean('to_customer') ? 'message-sent' : 'noted');
    }

    /** Corrects the customer's contact details or address (a typo noticed before shipping). */
    public function updateCustomer(Request $request, Order $order, OrderHistory $history): RedirectResponse
    {
        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_email' => ['required', 'email', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:20'],
            'address' => ['array'],
            'address.*' => ['nullable', 'string', 'max:160'],
            'staff_note' => ['nullable', 'string', 'max:2000'],
        ]);
        $address = $order->shipping_address === null ? null : [...$order->shipping_address, ...array_intersect_key($data['address'] ?? [], array_flip(['name', 'phone', 'city', 'district', 'street', 'building', 'postal_code', 'notes']))];
        $order->update([
            'customer_name' => $data['customer_name'],
            'customer_email' => mb_strtolower($data['customer_email']),
            'customer_phone' => $data['customer_phone'] ?? null,
            'shipping_address' => $address,
            'staff_note' => $data['staff_note'] ?? null,
        ]);
        $history->record($order, 'details_changed', [], $request->user(), public: false);

        return back()->with('status', 'saved');
    }

    /** @return Builder<Order> */
    private function filtered(Request $request, string $tab): Builder
    {
        $search = trim((string) $request->query('q', ''));
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

        return Order::query()
            ->when($tab === 'to_fulfil', fn (Builder $q) => $q->toFulfil())
            ->when($tab === 'unpaid', fn (Builder $q) => $q->where('status', Order::PENDING))
            ->when($tab === 'cod', fn (Builder $q) => $q->where('payment_status', 'cod')->where('status', '!=', Order::CANCELLED))
            // Cash on delivery not confirmed on WhatsApp yet (or the message was refused): call before preparing.
            ->when($tab === 'unconfirmed', fn (Builder $q) => $q->where('payment_status', 'cod')->where('status', Order::PROCESSING)->whereIn('cod_confirmation', ['sent', 'failed']))
            ->when($tab === 'shipped', fn (Builder $q) => $q->whereIn('status', [Order::SHIPPED, Order::DELIVERED]))
            ->when($tab === 'completed', fn (Builder $q) => $q->where('status', Order::COMPLETED))
            ->when($tab === 'cancelled', fn (Builder $q) => $q->whereIn('status', [Order::CANCELLED, Order::REFUNDED]))
            ->when($search !== '', fn (Builder $q) => $q->where(fn ($w) => $w->where('number', ltrim($search, '#'))
                ->orWhere('customer_email', 'like', $like)->orWhere('customer_name', 'like', $like)->orWhere('customer_phone', 'like', $like)))
            ->when($request->date('from'), fn (Builder $q, $from) => $q->where('created_at', '>=', $from->startOfDay()))
            ->when($request->date('to'), fn (Builder $q, $to) => $q->where('created_at', '<=', $to->endOfDay()));
    }
}
