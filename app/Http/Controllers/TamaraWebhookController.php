<?php

namespace App\Http\Controllers;

use App\Billing\Payments\TamaraClient;
use App\Models\Payment;
use App\Store\Orders\InstalmentPayments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Tamara's order events (order_approved, order_authorised, order_captured, ...). Only an event
 * carrying a token our notification token signs is used (tamaraToken in the address, or the
 * bearer token); it names Tamara's order, which is then read back from Tamara's API: an
 * approved order is authorised and captured there (InstalmentPayments).
 */
class TamaraWebhookController extends Controller
{
    public function __invoke(Request $request, TamaraClient $tamara, InstalmentPayments $instalments): JsonResponse
    {
        $token = (string) ($request->query('tamaraToken') ?: $request->bearerToken());
        if (! $tamara->verifyNotification($token)) {
            Log::warning('tamara.unsigned_notification', ['event' => $request->input('event_type')]);

            return response()->json(['received' => false], 403);
        }

        $orderId = (string) $request->input('order_id', '');
        $payment = $orderId !== '' && strlen($orderId) <= 64 ? Payment::query()->where('provider', 'tamara')->where('transaction_id', $orderId)->first() : null;
        if ($payment) {
            $instalments->refresh($payment);
        }

        // Always acknowledged once signed, so Tamara does not retry for orders we don't know.
        return response()->json(['received' => true]);
    }
}
