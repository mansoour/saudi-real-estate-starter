<?php

namespace App\Console\Commands;

use App\Models\Cart;
use App\Models\Order;
use App\Notifications\MemberNotification;
use App\Settings\SettingsService;
use App\Store\Orders\OrderManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('store:tick')]
#[Description('Cancel unpaid orders past their time (their stock goes back), complete delivered orders, and remind members of carts left behind')]
class StoreTickCommand extends Command
{
    public function handle(OrderManager $orders, SettingsService $settings): int
    {
        $lapsed = 0;
        Order::query()->where('status', Order::PENDING)->where('payment_status', 'unpaid')->whereNotNull('expires_at')->where('expires_at', '<', now())
            ->each(function (Order $order) use ($orders, &$lapsed): void {
                $orders->lapse($order);
                $lapsed += $order->refresh()->status === Order::CANCELLED ? 1 : 0;
            });

        $completed = 0;
        $days = (int) $settings->get('store.complete_after_days');
        if ($days > 0) {
            Order::query()->where('status', Order::DELIVERED)->whereIn('payment_status', ['paid', 'partially_refunded'])->where('delivered_at', '<', now()->subDays($days))
                ->each(function (Order $order) use ($orders, &$completed): void {
                    $orders->complete($order);
                    $completed++;
                });
        }

        $reminded = 0;
        $hours = (int) $settings->get('store.cart_reminder_hours');
        if ($hours > 0 && $settings->get('store.enabled')) {
            Cart::query()->whereNotNull('user_id')->whereNull('reminded_at')->where('updated_at', '<', now()->subHours($hours))->where('updated_at', '>', now()->subDays(7))
                ->whereHas('items')->with('user')->each(function (Cart $cart) use (&$reminded): void {
                    $count = (int) $cart->items()->sum('quantity');
                    $cart->user?->notify(new MemberNotification('cart_reminder', ['count' => $count], route('cart.show')));
                    $cart->forceFill(['reminded_at' => now()])->saveQuietly();
                    $reminded++;
                });
        }

        $this->info("{$lapsed} unpaid orders cancelled, {$completed} completed, {$reminded} cart reminders.");

        return self::SUCCESS;
    }
}
