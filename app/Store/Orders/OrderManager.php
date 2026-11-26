<?php

namespace App\Store\Orders;

use App\Billing\Payments\InstalmentException;
use App\Billing\Payments\PaymobClient;
use App\Billing\Payments\PaymobException;
use App\Billing\Payments\Refunds;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderRequest;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\StoreCarrier;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Settings\SettingsService;
use App\Store\Inventory;
use App\Store\StoreException;
use Illuminate\Support\Facades\DB;

/**
 * Everything that happens to an order after it is placed: paid, shipped (in one or more
 * parcels), delivered, completed, cancelled or refunded (in full or in part, with returned
 * items back in stock), messages from the store, and the customer's requests to cancel or
 * return. Each step is written to the order's history and, where the customer should know,
 * sent to them.
 */
class OrderManager
{
    public function __construct(
        private readonly OrderHistory $history,
        private readonly OrderNotifier $notifier,
        private readonly Inventory $inventory,
        private readonly DigitalDelivery $digital,
        private readonly OrderPayments $payments,
        private readonly SettingsService $settings,
    ) {}

    /**
     * Paid (online, a confirmed transfer, cash collected or nothing to pay). An order
     * cancelled or lapsed before the money arrived opens again, its stock taken again.
     */
    public function markPaid(Order $order, ?Payment $payment = null, ?User $staff = null): void
    {
        $changed = DB::transaction(function () use ($order, $payment, $staff): ?string {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->isPaid() || $locked->payment_status === 'refunded') {
                return null;
            }
            $reopened = $locked->status === Order::CANCELLED;
            if ($reopened && ! $locked->stock_reserved) {
                try {
                    $this->inventory->reserve($locked->load('items'));
                } catch (StoreException) {
                    // Paid for what is no longer there: staff decide (ship later or refund); stock goes below zero.
                    $this->forceReserve($locked);
                }
            }
            $wasCod = $locked->payment_status === 'cod';
            $locked->update([
                'payment_status' => 'paid',
                'paid_at' => now(),
                'status' => in_array($locked->status, [Order::PENDING, Order::CANCELLED], true) ? Order::PROCESSING : $locked->status,
                'cancelled_at' => $reopened ? null : $locked->cancelled_at,
                'cancel_reason' => $reopened ? null : $locked->cancel_reason,
                'expires_at' => null,
            ]);
            // Sold once paid: online, a confirmed transfer, or cash on delivery when it is collected.
            foreach ($locked->items as $item) {
                Product::query()->whereKey($item->product_id)->increment('sold_count', $item->quantity);
            }
            $this->history->record($locked, 'paid', ['method' => $payment?->payment_method ?? $locked->payment_method, 'reopened' => $reopened], $staff);

            return $wasCod ? 'cod' : ($reopened ? 'reopened' : 'paid');
        });
        if ($changed === null) {
            return;
        }

        $order->refresh();
        // Digital items first, so the payment email already carries their links, keys and texts.
        $delivered = $order->has_digital ? $this->digital->deliver($order, notify: false) : 0;
        if ($changed !== 'cod') {
            $this->notifier->customer($order->refresh(), 'order_paid');
            $this->notifier->staff($changed === 'reopened' ? 'staff_order_paid_late' : 'staff_new_order', $order);
        } elseif ($delivered > 0) {
            $this->notifier->customer($order->refresh(), 'order_digital');
        }
        $this->digital->closeIfDone($order->refresh());
    }

    /**
     * A parcel leaves: the items and quantities in it (order item id => quantity), the carrier
     * and tracking number. Once every physical item is shipped the order is shipped.
     *
     * @param  array<int, int>  $quantities
     *
     * @throws StoreException when nothing is left to ship of what was chosen
     */
    public function ship(Order $order, array $quantities, ?StoreCarrier $carrier, ?string $carrierName, ?string $tracking, ?string $note, User $staff, bool $notify = true): Shipment
    {
        if (! in_array($order->status, [Order::PROCESSING, Order::SHIPPED], true)) {
            throw new StoreException('not_shippable');
        }
        $shipment = DB::transaction(function () use ($order, $quantities, $carrier, $carrierName, $tracking, $note, $staff): Shipment {
            $lines = [];
            foreach ($order->items()->lockForUpdate()->get() as $item) {
                $quantity = min(max(0, (int) ($quantities[$item->id] ?? 0)), $item->toShip());
                if ($quantity > 0) {
                    $item->increment('shipped_quantity', $quantity);
                    $lines[$item->id] = $quantity;
                }
            }
            if ($lines === []) {
                throw new StoreException('nothing_to_ship');
            }
            $shipment = $order->shipments()->create([
                'store_carrier_id' => $carrier?->id,
                'carrier_name' => $carrier?->name ?? $carrierName,
                'tracking_number' => $tracking,
                'tracking_url' => $carrier?->trackingLink($tracking),
                'status' => 'shipped',
                'items' => $lines,
                'note' => $note,
                'shipped_at' => now(),
                'created_by' => $staff->id,
            ]);
            $left = $order->items()->get()->sum(fn (OrderItem $item) => $item->toShip());
            $order->update([
                'fulfillment_status' => $left > 0 ? 'partial' : 'fulfilled',
                'status' => $left > 0 ? $order->status : Order::SHIPPED,
                'shipped_at' => $order->shipped_at ?? now(),
            ]);
            $this->history->record($order, 'shipped', ['carrier' => $shipment->carrier_name, 'tracking' => $tracking, 'shipment' => $shipment->id, 'partial' => $left > 0], $staff);

            return $shipment;
        });
        if ($notify) {
            $this->notifier->customer($order->refresh(), 'order_shipped', ['carrier' => (string) $shipment->carrier_name, 'tracking' => (string) $tracking]);
        }

        return $shipment;
    }

    /** A parcel's progress (in transit, out for delivery, delivered, returned); all delivered: the order is delivered. */
    public function updateShipment(Shipment $shipment, string $status, User $staff, bool $collected = false): void
    {
        $shipment->update(['status' => $status, 'delivered_at' => $status === 'delivered' ? ($shipment->delivered_at ?? now()) : $shipment->delivered_at]);
        $order = $shipment->order;
        $this->history->record($order, 'shipment_updated', ['shipment' => $shipment->id, 'status' => $status], $staff);

        $allDelivered = $order->fulfillment_status === 'fulfilled' && $order->shipments()->where('status', '!=', 'delivered')->doesntExist();
        if ($allDelivered && in_array($order->status, [Order::SHIPPED, Order::PROCESSING], true)) {
            $order->update(['status' => Order::DELIVERED, 'delivered_at' => now()]);
            $this->history->record($order, 'delivered', [], $staff);
            $this->notifier->customer($order, 'order_delivered');
        } elseif (in_array($status, ['out_for_delivery', 'returned'], true)) {
            $this->notifier->customer($order, 'order_shipment', ['status' => __('store.shipment_statuses.'.$status, [], $order->locale)]);
        }
        if ($collected && $order->payment_status === 'cod') {
            $this->markPaid($order, null, $staff);
        }
    }

    /** Finished: delivered (or collected) and nothing more to do. */
    public function complete(Order $order, ?User $staff = null): void
    {
        if ($order->isClosed() || ! $order->isPaid()) {
            throw new StoreException('not_completable');
        }
        $order->update(['status' => Order::COMPLETED, 'completed_at' => now(), 'delivered_at' => $order->delivered_at ?? now()]);
        $this->history->record($order, 'completed', [], $staff);
    }

    /**
     * Cancels an order nothing of which has left: stock goes back, open payments close and
     * download links stop. A paid order is refunded in full at the same time.
     *
     * @throws StoreException when something was already shipped or delivered
     */
    public function cancel(Order $order, ?string $reason, ?User $staff = null, bool $sendBack = false): void
    {
        $order->loadMissing('items');
        if (! $order->cancellable()) {
            throw new StoreException('not_cancellable');
        }
        $wasPaid = $order->isPaid();
        if ($wasPaid) {
            $this->refund($order, (float) $order->total - (float) $order->refunded_amount, [], $reason ?: __('store.admin.orders.cancelled_refund'), $staff, $sendBack, restock: false, close: false);
        }
        DB::transaction(function () use ($order, $reason, $staff, $wasPaid): void {
            if ($wasPaid) {
                // Units refunded earlier already came off the count.
                foreach ($order->items as $item) {
                    $this->unsell($item, $item->quantity - $item->refunded_quantity);
                }
            }
            $this->inventory->release($order, $staff);
            $this->payments->closeOpen($order);
            foreach ($order->items as $item) {
                $this->digital->revoke($item);
            }
            $order->update(['status' => Order::CANCELLED, 'cancelled_at' => now(), 'cancel_reason' => $reason, 'expires_at' => null]);
            $this->history->record($order, 'cancelled', ['reason' => $reason, 'by' => $staff ? 'staff' : 'customer'], $staff);
        });
        $this->notifier->customer($order->refresh(), 'order_cancelled', ['reason' => (string) $reason]);
    }

    /**
     * An order whose payment could not start (Tabby or Tamara turned it down at checkout):
     * cancelled without a word to the customer, who is still at checkout and chooses another
     * way to pay. Its stock goes back and its coupon use is freed.
     */
    public function withdraw(Order $order, string $reason): void
    {
        if (! $order->awaitsPayment()) {
            return;
        }
        DB::transaction(function () use ($order, $reason): void {
            $this->inventory->release($order->load('items'));
            $this->payments->closeOpen($order);
            $order->update(['status' => Order::CANCELLED, 'cancelled_at' => now(), 'cancel_reason' => $reason, 'expires_at' => null]);
            $this->history->record($order, 'cancelled', ['reason' => $reason, 'by' => 'system']);
        });
    }

    /** An unpaid order past its time: cancelled quietly (stock back), the customer told. */
    public function lapse(Order $order): void
    {
        if (! $order->awaitsPayment()) {
            return;
        }
        // A receipt staff have not checked yet keeps the order open.
        if ($order->payments()->where('status', Payment::REVIEW)->exists()) {
            return;
        }
        DB::transaction(function () use ($order): void {
            $this->inventory->release($order->load('items'));
            $this->payments->closeOpen($order);
            $order->update(['status' => Order::CANCELLED, 'cancelled_at' => now(), 'cancel_reason' => 'unpaid', 'expires_at' => null]);
            $this->history->record($order, 'cancelled', ['reason' => 'unpaid', 'by' => 'system']);
        });
        $this->notifier->customer($order->refresh(), 'order_cancelled', ['reason' => __('store.orders.unpaid_reason', [], $order->locale)]);
    }

    /**
     * Gives money back: an amount (up to what is left), optionally for returned items
     * (order item id => quantity), put back in stock when $restock. Through Paymob when
     * $sendBack and possible, else recorded as sent back by hand.
     *
     * @param  array<int, int>  $quantities
     *
     * @throws StoreException when nothing is left to refund or Paymob refuses
     */
    public function refund(Order $order, float $amount, array $quantities, string $note, ?User $staff, bool $sendBack = false, bool $restock = true, bool $close = true): void
    {
        $left = round((float) $order->total - (float) $order->refunded_amount, 2);
        $amount = round(min($amount, $left), 2);
        if (! $order->isPaid() || $amount <= 0) {
            throw new StoreException('nothing_to_refund');
        }
        $payment = $order->payments()->whereIn('status', [Payment::PAID])->first();
        $refunds = app(Refunds::class);
        if ($sendBack && $payment && $refunds->canSendBack($payment)) {
            try {
                $sent = app(PaymobClient::class)->refund((string) $payment->transaction_id, (int) round($amount * 100));
                // Kept before the order changes: if saving the refund below fails, the money has still gone back.
                app(AuditLogger::class)->record('payments.refund_sent', $payment, ['order' => $order->number, 'amount' => (string) $amount, 'provider' => 'paymob', 'refund_transaction' => (string) ($sent['id'] ?? '')], actor: $staff);
                $note = trim(__('admin.payments.refunded_through', ['provider' => __('billing.providers.paymob'), 'id' => (string) ($sent['id'] ?? '—'), 'amount' => $order->money($amount)])."\n".$note);
            } catch (PaymobException $exception) {
                throw new StoreException('refund_failed', ['reason' => (string) __('admin.integrations.paymob.reasons.'.$exception->reason)]);
            }
        } elseif ($sendBack && $payment && in_array($payment->provider, Payment::INSTALMENTS, true)) {
            try {
                $refundId = app(InstalmentPayments::class)->refund($payment, $amount, $note);
                app(AuditLogger::class)->record('payments.refund_sent', $payment, ['order' => $order->number, 'amount' => (string) $amount, 'provider' => $payment->provider, 'refund_transaction' => $refundId], actor: $staff);
                $note = trim(__('admin.payments.refunded_through', ['provider' => __('billing.providers.'.$payment->provider), 'id' => $refundId ?: '—', 'amount' => $order->money($amount)])."\n".$note);
            } catch (InstalmentException $exception) {
                throw new StoreException('refund_failed', ['reason' => (string) __('admin.integrations.instalments.reasons.'.$exception->reason)]);
            }
        }

        DB::transaction(function () use ($order, $amount, $quantities, $note, $staff, $restock, $payment, $close): void {
            foreach ($order->items()->lockForUpdate()->get() as $item) {
                $quantity = min(max(0, (int) ($quantities[$item->id] ?? 0)), $item->quantity - $item->refunded_quantity);
                if ($quantity < 1) {
                    continue;
                }
                $item->increment('refunded_quantity', $quantity);
                $this->unsell($item, $quantity);
                if ($item->isDigital()) {
                    $this->digital->revoke($item);
                } elseif ($restock && $item->shipped_quantity > 0) {
                    $this->inventory->restock($item, $quantity, $staff);
                }
            }
            $refunded = round((float) $order->refunded_amount + $amount, 2);
            $full = $refunded >= (float) $order->total - 0.009;
            $order->update([
                'refunded_amount' => $refunded,
                'payment_status' => $full ? 'refunded' : 'partially_refunded',
                'status' => $full && $close ? Order::REFUNDED : $order->status,
            ]);
            if ($payment && $full) {
                $payment->update(['status' => Payment::REFUNDED, 'refunded_at' => now(), 'refund_note' => $note, 'refunded_by' => $staff?->id]);
            }
            $this->history->record($order, 'refunded', ['amount' => $order->money($amount), 'note' => $note, 'full' => $full], $staff);
        });
        $this->notifier->customer($order->refresh(), 'order_refunded', ['amount' => $order->money($amount)]);
    }

    /** A note in the order's history; a message to the customer when $toCustomer. */
    public function note(Order $order, string $text, User $staff, bool $toCustomer): void
    {
        $this->history->record($order, $toCustomer ? 'message' : 'note', ['text' => $text], $staff);
        if ($toCustomer) {
            $this->notifier->customer($order, 'order_message', ['message' => $text]);
        }
    }

    /**
     * The customer asks to cancel (an unpaid order is cancelled at once) or to return items
     * they received within the return period.
     *
     * @param  array<int, int>  $quantities
     *
     * @throws StoreException when the request isn't possible now
     */
    public function request(Order $order, string $type, string $reason, ?string $details, array $quantities = []): ?OrderRequest
    {
        $order->loadMissing('items');
        if ($order->requests()->where('status', 'open')->exists()) {
            throw new StoreException('request_open');
        }
        if ($type === 'cancel') {
            if (! $this->settings->get('store.cancel_requests') || ! $order->cancellable()) {
                throw new StoreException('not_cancellable');
            }
            if ($order->awaitsPayment() || $order->payment_status === 'cod') {
                $this->cancel($order, __('store.orders.reasons.'.$reason, [], $order->locale));

                return null;
            }
        } else {
            $days = (int) $this->settings->get('store.return_days');
            $since = $order->delivered_at ?? $order->completed_at;
            if ($days === 0 || ! in_array($order->status, [Order::DELIVERED, Order::COMPLETED], true) || $since === null || $since->copy()->addDays($days)->isPast()) {
                throw new StoreException('not_returnable', ['days' => $days]);
            }
            $quantities = collect($quantities)->map(fn ($quantity, $itemId) => min((int) $quantity, (int) ($order->items->firstWhere('id', (int) $itemId)?->quantity ?? 0)))->filter(fn ($quantity) => $quantity > 0)->all();
            if ($quantities === []) {
                throw new StoreException('choose_items');
            }
        }

        $request = $order->requests()->create(['type' => $type, 'reason' => $reason, 'details' => $details, 'items' => $type === 'return' ? $quantities : null]);
        $this->history->record($order, 'request', ['type' => $type, 'reason' => $reason], public: false);
        $this->notifier->staff('staff_order_request', $order, ['type' => __('store.requests.types.'.$type)]);

        return $request;
    }

    /** Staff answer a request: an approved cancellation cancels (and refunds) the order. */
    public function decide(OrderRequest $request, bool $approve, ?string $note, User $staff, bool $sendBack = false): void
    {
        abort_unless($request->status === 'open', 404);
        $order = $request->order;
        if ($approve && $request->type === 'cancel') {
            $this->cancel($order, $note ?: __('store.orders.reasons.'.$request->reason, [], $order->locale), $staff, $sendBack);
        }
        $request->update(['status' => $approve ? 'approved' : 'declined', 'staff_note' => $note, 'decided_by' => $staff->id, 'decided_at' => now()]);
        $this->history->record($order, 'request_answered', ['type' => $request->type, 'approved' => $approve, 'note' => $note], $staff);
        $this->notifier->customer($order->refresh(), 'order_request_answered', [
            'type' => __('store.requests.types.'.$request->type, [], $order->locale),
            'answer' => __('store.requests.answers.'.($approve ? 'approved' : 'declined'), [], $order->locale),
            'note' => (string) $note,
        ]);
    }

    /** Takes refunded or cancelled units off the product's sold count, never below zero. */
    private function unsell(OrderItem $item, int $quantity): void
    {
        if ($quantity < 1 || $item->product_id === null) {
            return;
        }
        Product::query()->whereKey($item->product_id)
            ->update(['sold_count' => DB::raw('CASE WHEN sold_count > '.$quantity.' THEN sold_count - '.$quantity.' ELSE 0 END')]);
    }

    /** Takes the stock even if it goes below zero (an order paid for after it lapsed). */
    private function forceReserve(Order $order): void
    {
        $original = Product::query()->whereIn('id', $order->items->pluck('product_id'))->pluck('allow_backorder', 'id');
        Product::query()->whereIn('id', $original->keys())->update(['allow_backorder' => true]);
        try {
            $this->inventory->reserve($order);
        } finally {
            foreach ($original as $id => $allow) {
                Product::query()->whereKey($id)->update(['allow_backorder' => $allow]);
            }
        }
    }
}
