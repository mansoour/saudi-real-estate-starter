<?php

namespace App\Http\Controllers;

use App\Jobs\HandleWhatsAppMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * YCloud's events for WhatsApp (ADR-016). Each request is signed: the YCloud-Signature header
 * holds "t=TIMESTAMP,s=SIGNATURE", where the signature is the HMAC-SHA256 (hex) of
 * "TIMESTAMP.RAW_BODY" with the webhook's secret (entered in Admin → Integrations). Unsigned,
 * wrongly signed or stale requests are refused. An incoming message is answered in the
 * background, once however often YCloud sends it.
 */
class YCloudWebhookController extends Controller
{
    /** Signed requests older or newer than this are refused (replays). */
    private const TOLERANCE_SECONDS = 300;

    public function __invoke(Request $request): Response
    {
        $secret = (string) config('services.ycloud.webhook_secret');
        abort_if($secret === '', 404);
        abort_unless($this->verified($request, $secret), 401);

        $event = (string) $request->input('id');
        if ($event !== '' && ! Cache::add('saas.whatsapp.event.'.$event, true, now()->addDay())) {
            return response()->noContent();
        }

        if ($request->input('type') === 'whatsapp.inbound_message.received' && is_array($inbound = $request->input('whatsappInboundMessage'))) {
            HandleWhatsAppMessage::dispatch($inbound);
        }

        return response()->noContent();
    }

    private function verified(Request $request, string $secret): bool
    {
        $parts = [];
        foreach (explode(',', (string) $request->header('YCloud-Signature')) as $part) {
            [$name, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            $parts[$name] = $value;
        }
        $timestamp = (int) ($parts['t'] ?? 0);
        $signature = (string) ($parts['s'] ?? '');

        return $timestamp > 0 && abs(time() - $timestamp) <= self::TOLERANCE_SECONDS && preg_match('/^[a-f0-9]{64}$/i', $signature)
            && hash_equals(hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret), strtolower($signature));
    }
}
