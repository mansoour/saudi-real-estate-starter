<?php

namespace App\Jobs;

use App\Models\Order;
use App\Store\Orders\OrderWhatsApp;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * An order's WhatsApp message (OrderWhatsApp), sent off the request so checkout and the admin
 * never wait for YCloud: an order update, or the cash on delivery confirmation.
 */
class SendOrderWhatsApp implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** A refused message is logged and noted on the order, not tried again (it is paid). */
    public int $tries = 1;

    /** @param  array<string, scalar|null>  $params */
    public function __construct(
        public readonly int $orderId,
        public readonly string $kind,
        public readonly ?string $type = null,
        public readonly array $params = [],
    ) {}

    public function handle(OrderWhatsApp $whatsapp): void
    {
        $order = Order::query()->find($this->orderId);
        if ($order === null) {
            return;
        }
        $this->kind === 'confirm' ? $whatsapp->sendConfirmation($order) : $whatsapp->sendUpdate($order, (string) $this->type, $this->params);
    }
}
