<?php

namespace App\Store\Orders;

use App\Models\Order;
use App\Notifications\MemberNotification;
use App\Notifications\StaffAlerts;
use App\Store\Notifications\GuestOrderNotification;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the customer about their order: a member through their notification channels (in the
 * app, by email, on Telegram or WhatsApp as they chose), a guest by email in the language they
 * ordered in. Every order email carries the order's summary (OrderMail), and the delivery of
 * digital items when there is one. Staff hear of new orders and what needs their hand.
 */
class OrderNotifier
{
    /** Types whose email always goes: the customer needs them to pay, receive or keep a record. */
    public const ALWAYS_EMAIL = ['order_placed', 'order_paid', 'order_digital', 'order_refunded'];

    /** @param  array<string, scalar|null>  $extra */
    public function customer(Order $order, string $type, array $extra = []): void
    {
        $params = [
            'order' => $order->id,
            'number' => $order->number,
            'total' => $order->money($order->total),
            ...$extra,
        ];
        $user = $order->user;
        $email = in_array($type, self::ALWAYS_EMAIL, true);
        // On WhatsApp too, when the customer asked for it at checkout.
        app(OrderWhatsApp::class)->update($order, $type, $params);

        if ($user !== null) {
            $user->notify(new MemberNotification($type, $params, route('orders.show', $order), forceEmail: $email));

            return;
        }

        Notification::route('mail', $order->customer_email)
            ->notify((new GuestOrderNotification($type, $params, $order->customerUrl(), (string) $order->customer_name))->locale($order->locale));
    }

    /** @param  array<string, scalar|null>  $params */
    public function staff(string $type, Order $order, array $params = []): void
    {
        StaffAlerts::send($type, [
            'number' => $order->number,
            'name' => (string) $order->customer_name,
            'total' => $order->money($order->total),
            ...$params,
        ], route('admin.store.orders.show', $order));
    }
}
