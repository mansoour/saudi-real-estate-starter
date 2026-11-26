<?php

namespace App\Store\Orders;

use App\Billing\Payments\Checkout;
use App\Jobs\SendOrderWhatsApp;
use App\Models\Order;
use App\Models\User;
use App\Notifications\NotificationCatalog;
use App\Notifications\NotificationPresenter;
use App\Services\Chats\ChatChannels;
use App\Services\WhatsApp\WhatsAppError;
use App\Services\WhatsApp\YCloudClient;
use App\Settings\SettingsService;
use App\Store\StoreException;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;

/**
 * Orders on WhatsApp, for customers who ticked checkout's box (WhatsApp only allows business
 * messages people agreed to, as approved templates):
 *
 * - Order updates (the types chosen in Store → Settings → WhatsApp) go to the order's phone as
 *   the template set in Admin → Chats → Channels, with the update's title and its text and link.
 *   A member who gets their notifications on WhatsApp already is left to that.
 * - Cash on delivery: the order is confirmed before it is prepared. The customer gets the
 *   confirmation template (their name, the order number, the total) with two quick reply
 *   buttons, Confirm and Cancel; each button carries a signed code naming the order, accepted
 *   only from the order's own number. Staff see which orders are not confirmed yet.
 *
 * Messages are sent in the background (SendOrderWhatsApp); a refused one is logged and the
 * order's history says so.
 */
class OrderWhatsApp
{
    /** The order updates that can go on WhatsApp. */
    public const TYPES = ['order_placed', 'order_paid', 'order_shipped', 'order_shipment', 'order_delivered', 'order_digital', 'order_cancelled', 'order_refunded', 'order_message', 'order_request_answered'];

    public const DEFAULT_TYPES = ['order_placed', 'order_paid', 'order_shipped', 'order_delivered', 'order_cancelled'];

    public function __construct(
        private readonly SettingsService $settings,
        private readonly ChatChannels $channels,
        private readonly YCloudClient $ycloud,
    ) {}

    /** WhatsApp is on and set up (Admin → Chats → Channels, and YCloud's key). */
    public function ready(): bool
    {
        return $this->channels->on('whatsapp') && $this->ycloud->configured();
    }

    /** Order updates go on WhatsApp: switched on, with the template to send them as. */
    public function updatesOn(): bool
    {
        return (bool) $this->settings->get('store.whatsapp_updates') && $this->channels->value('whatsapp', 'template') !== '' && $this->ready();
    }

    /** Cash on delivery orders are confirmed on WhatsApp: switched on, with its template. */
    public function confirmationOn(): bool
    {
        return (bool) $this->settings->get('store.cod_confirm') && (string) $this->settings->get('store.cod_confirm_template') !== '' && $this->ready();
    }

    /** Checkout asks whether the customer wants their order on WhatsApp. */
    public function offered(): bool
    {
        return $this->updatesOn() || $this->confirmationOn();
    }

    /** This order will be confirmed on WhatsApp. */
    public function confirms(Order $order): bool
    {
        return $order->payment_method === 'cod' && $order->whatsapp_updates && $this->phone($order) !== null && $this->confirmationOn();
    }

    /**
     * An order update, sent in the background when the customer wants it on WhatsApp.
     *
     * @param  array<string, scalar|null>  $params
     */
    public function update(Order $order, string $type, array $params): void
    {
        if (! $order->whatsapp_updates || ! in_array($type, (array) $this->settings->get('store.whatsapp_types'), true) || ! $this->updatesOn() || $this->phone($order) === null) {
            return;
        }
        // Their own WhatsApp notifications carry it already.
        if ($order->user !== null && NotificationCatalog::onWhatsApp($order->user)) {
            return;
        }
        // The confirmation is the first message of a cash on delivery order; a "no" there was just answered.
        if (($type === 'order_placed' && $this->confirms($order)) || ($type === 'order_cancelled' && $order->cod_confirmation === 'declined')) {
            return;
        }
        SendOrderWhatsApp::dispatch($order->id, 'update', $type, $params)->afterCommit();
    }

    /** Asks the customer of a cash on delivery order to confirm it, in the background. */
    public function askToConfirm(Order $order): void
    {
        if ($this->confirms($order)) {
            SendOrderWhatsApp::dispatch($order->id, 'confirm')->afterCommit();
        }
    }

    /**
     * Sends an update now (from the job).
     *
     * @param  array<string, scalar|null>  $params
     */
    public function sendUpdate(Order $order, string $type, array $params): void
    {
        $this->inLocale($order, function () use ($order, $type, $params): void {
            $text = app(NotificationPresenter::class)->text($type, $params);
            $link = $order->user_id !== null ? route('orders.show', $order) : $order->customerUrl();
            $this->sendTemplate($order, $this->channels->value('whatsapp', 'template'), [$text['title'], trim($text['body'].' '.$link)], [], 'whatsapp_sent', ['type' => $type]);
        });
    }

    /** Sends the confirmation now (from the job). */
    public function sendConfirmation(Order $order): void
    {
        if ($order->payment_status !== 'cod' || $order->status === Order::CANCELLED || in_array($order->cod_confirmation, ['confirmed', 'declined'], true)) {
            return;
        }
        $this->inLocale($order, function () use ($order): void {
            $first = trim((string) strtok(trim((string) $order->customer_name), ' ')) ?: (string) $order->customer_name;
            $sent = $this->sendTemplate($order, (string) $this->settings->get('store.cod_confirm_template'), [$first, '#'.$order->number, $order->money($order->total)],
                [$this->payload('confirm', $order), $this->payload('cancel', $order)], 'cod_confirmation_sent');
            $order->forceFill(['cod_confirmation' => $sent ? 'sent' : 'failed'])->save();
        });
    }

    /**
     * A button the customer pressed (its code) from $number: the order confirmed or cancelled.
     * Returns the reply to send them, or null when the code is not an order's.
     */
    public function answer(string $code, string $number): ?string
    {
        if (preg_match('/^cod:(confirm|cancel):(\d+):([a-f0-9]{20})$/', $code, $match) !== 1) {
            return null;
        }
        [, $action, $id, $signature] = $match;
        $order = Order::query()->find((int) $id);
        if ($order === null || ! hash_equals($this->signature($order), $signature) || preg_replace('/\D/', '', (string) $this->phone($order)) !== preg_replace('/\D/', '', $number)) {
            Log::warning('store.whatsapp.unknown_answer', ['order' => $id]);

            return null;
        }

        return $this->inLocale($order, fn () => $action === 'confirm' ? $this->confirm($order) : $this->decline($order));
    }

    /** Staff confirmed the order with the customer themselves (a call). */
    public function confirmByStaff(Order $order, User $staff): void
    {
        if ($order->payment_status !== 'cod' || $order->cod_confirmation === 'confirmed') {
            return;
        }
        $order->update(['cod_confirmation' => 'confirmed', 'cod_confirmed_at' => now()]);
        app(OrderHistory::class)->record($order, 'cod_confirmed', ['by' => 'staff'], $staff);
    }

    private function confirm(Order $order): string
    {
        if ($order->status === Order::CANCELLED) {
            return __('store.whatsapp.already_cancelled', ['number' => $order->number]);
        }
        if ($order->cod_confirmation !== 'confirmed') {
            $order->update(['cod_confirmation' => 'confirmed', 'cod_confirmed_at' => now()]);
            app(OrderHistory::class)->record($order, 'cod_confirmed', ['by' => 'customer'], public: true);
        }

        return __('store.whatsapp.confirmed', ['number' => $order->number]);
    }

    private function decline(Order $order): string
    {
        if ($order->status === Order::CANCELLED) {
            return __('store.whatsapp.already_cancelled', ['number' => $order->number]);
        }
        if ($order->payment_status !== 'cod' || ! $order->cancellable()) {
            return __('store.whatsapp.cannot_cancel', ['number' => $order->number, 'url' => $order->customerUrl()]);
        }
        $order->update(['cod_confirmation' => 'declined']);
        try {
            app(OrderManager::class)->cancel($order, __('store.whatsapp.cancel_reason'));
        } catch (StoreException) {
            return __('store.whatsapp.cannot_cancel', ['number' => $order->number, 'url' => $order->customerUrl()]);
        }
        app(OrderHistory::class)->record($order, 'cod_declined', [], public: true);

        return __('store.whatsapp.cancelled', ['number' => $order->number]);
    }

    /**
     * Sends a template to the order's phone; true when WhatsApp took it. The order's history
     * notes it ($event) or the refusal.
     *
     * @param  list<string>  $values
     * @param  list<string>  $buttons
     * @param  array<string, scalar|null>  $data
     */
    private function sendTemplate(Order $order, string $template, array $values, array $buttons, string $event, array $data = []): bool
    {
        $phone = $this->phone($order);
        if ($phone === null || $template === '') {
            return false;
        }
        // WhatsApp refuses template values with line breaks, tabs or long runs of spaces.
        $values = array_map(fn (string $value) => trim((string) preg_replace('/\s+/u', ' ', $value)), $values);

        try {
            $this->ycloud->sendTemplate($phone, $template, $this->channels->value('whatsapp', 'template_language') ?: 'ar', $values, $buttons);
            app(OrderHistory::class)->record($order, $event, $data);

            return true;
        } catch (WhatsAppError $error) {
            Log::warning('store.whatsapp.refused', ['order' => $order->id, 'reason' => $error->getMessage()]);
            app(OrderHistory::class)->record($order, 'whatsapp_failed', [...$data, 'reason' => mb_substr($error->getMessage(), 0, 200)]);

            return false;
        }
    }

    /** The order's phone in international form (+9665…), or null. */
    private function phone(Order $order): ?string
    {
        return filled($order->customer_phone) ? Checkout::normalizeMobile((string) $order->customer_phone) : null;
    }

    private function payload(string $action, Order $order): string
    {
        return 'cod:'.$action.':'.$order->id.':'.$this->signature($order);
    }

    /** Ties a button's code to its order, so a code can't be made up for another order. */
    private function signature(Order $order): string
    {
        return substr(hash_hmac('sha256', 'cod|'.$order->id.'|'.$order->access_token, (string) config('app.key')), 0, 20);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function inLocale(Order $order, callable $callback): mixed
    {
        $previous = App::getLocale();
        App::setLocale($order->locale ?: $previous);

        try {
            return $callback();
        } finally {
            App::setLocale($previous);
        }
    }
}
