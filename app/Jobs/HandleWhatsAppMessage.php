<?php

namespace App\Jobs;

use App\Services\WhatsApp\WhatsAppConversation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * A WhatsApp message that came in through YCloud's webhook, answered off the request: YCloud
 * gets its quick 200 and an AI answer may take a few seconds (ADR-016).
 */
class HandleWhatsAppMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    /**
     * @param  array<string, mixed>  $inbound  YCloud's whatsappInboundMessage
     */
    public function __construct(public readonly array $inbound) {}

    public function handle(WhatsAppConversation $conversation): void
    {
        $conversation->handle($this->inbound);
    }
}
